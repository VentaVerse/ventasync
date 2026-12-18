import { initCategoryCombo } from './group-form';
import { isPermissionDenied } from '../ui/permission-denied';

function csrf() {
    return document.querySelector('meta[name="csrf-token"]')?.content || '';
}

function postForm(url, body) {
    return fetch(url, {
        method: 'POST',
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
        body,
    }).then((r) => {
        const wait = Number(r.headers.get('Retry-After')) || 0;
        return r.json().then((data) => ({ ok: r.ok, status: r.status, denied: isPermissionDenied(r.status, data), wait, data }), () => ({ ok: false, status: r.status, wait, data: null }));
    });
}

function firstError(data) {
    if (!data) return 'Could not reach the server. Try again in a moment.';
    if (data.errors) {
        const list = Object.values(data.errors).flat();
        if (list.length) return String(list[0]);
    }
    return data.message || 'Something went wrong. Nothing was saved.';
}

function swapPreview(box, html) {
    const doc = new DOMParser().parseFromString('<div>' + html + '</div>', 'text/html');
    box.replaceChildren(...Array.from(doc.body.firstChild.childNodes));
}

function sayInPreview(box, text) {
    const warn = document.createElement('div');
    warn.className = 'banner banner--bad be-warn be-warn--bad';
    const span = document.createElement('span');
    span.textContent = text;
    warn.appendChild(span);
    box.querySelectorAll('.be-warn--error').forEach((n) => n.remove());
    warn.classList.add('be-warn--error');
    box.appendChild(warn);
}

function initRun(root, form) {
    const modal = root.querySelector('[data-be-run]');
    if (!modal) return null;
    const card = modal.querySelector('[data-be-run-modal]');
    const spinner = modal.querySelector('[data-be-run-spinner]');
    const done = modal.querySelector('[data-be-run-done]');
    const failed = modal.querySelector('[data-be-run-failed]');
    const title = modal.querySelector('[data-be-run-title]');
    const saved = modal.querySelector('[data-be-run-saved]');
    const text = modal.querySelector('[data-be-run-text]');
    const stop = modal.querySelector('[data-be-run-stop]');
    const ok = modal.querySelector('[data-be-run-ok]');
    let stopAsked = false;
    let target = '';
    let runTitle = '';

    function draw(state, sentence) {
        modal.hidden = false;
        document.body.classList.add('is-overlay-open');
        card.setAttribute('data-state', state);
        spinner.hidden = state !== 'running';
        done.hidden = state !== 'done';
        failed.hidden = state !== 'failed' && state !== 'stopped';
        title.textContent = state === 'running' ? runTitle : (state === 'done' ? 'Saved and sent' : (state === 'stopped' ? 'Sending stopped' : 'Saved, but not all were sent'));
        text.textContent = sentence || '';
        stop.hidden = state !== 'running';
        ok.hidden = state === 'running';
        if (state !== 'running') ok.focus();
    }

    function settle(answer) {
        if (!answer.ok || !answer.data || !answer.data.run) {
            draw('failed', firstError(answer.data));
            return null;
        }
        const run = answer.data.run;
        if (run.status === 'running') {
            draw('running', answer.data.outcome || '');
            return run;
        }
        draw(run.status === 'stopped' ? 'stopped' : (run.status === 'failed' || run.failed > 0 ? 'failed' : 'done'), answer.data.outcome || '');
        return null;
    }

    let waits = 0;

    function drive(stepUrl, stopUrl) {
        const url = stopAsked ? stopUrl : stepUrl;
        postForm(url, new FormData()).then((answer) => {
            if (answer.denied) {
                draw('stopped', '');
                return;
            }
            if (answer.status === 423 && answer.data && answer.data.busy) {
                waits += 1;
                if (waits <= 15) {
                    window.setTimeout(() => drive(stepUrl, stopUrl), 2000);
                    return;
                }
                draw('failed', 'The previous step is still sending. Saved values are kept; send the rest from the Products page.');
                return;
            }
            if (answer.status === 429) {
                window.setTimeout(() => drive(stepUrl, stopUrl), Math.min(60, Math.max(1, answer.wait || 5)) * 1000);
                return;
            }
            waits = 0;
            const run = settle(answer);
            if (run) window.setTimeout(() => drive(stepUrl, stopUrl), 60);
        }, () => draw('failed', 'Could not reach the server. Saved values are kept; send the rest from the Products page.'));
    }

    stop.addEventListener('click', () => {
        stopAsked = true;
        stop.disabled = true;
    });
    ok.addEventListener('click', () => {
        window.location.assign(target);
    });

    return function start(data) {
        target = data.redirect;
        runTitle = data.title || 'Sending';
        saved.textContent = data.message || '';
        stopAsked = false;
        waits = 0;
        stop.disabled = false;
        draw('running', data.run.done + ' of ' + data.run.total + ' done');
        drive(data.step_url, data.stop_url);
    };
}

function init(form) {
    const root = form.closest('.be-page') || document;
    const box = form.querySelector('[data-be-preview]');
    const send = form.querySelector('[data-be-send]');
    const owned = Array.from(form.elements);
    const saveSend = owned.find((el) => el.hasAttribute('data-be-save')) || null;
    const dock = form.querySelector('[data-be-dock-text]');
    const say = form.querySelector('[data-be-say]');
    const buttons = owned.filter((el) => el.tagName === 'BUTTON' && el.type === 'submit');
    const previewUrl = form.getAttribute('data-preview-url');
    const startRun = initRun(root, form);
    let seq = 0;
    let timer = null;
    let sendTouched = false;
    let sendAutoOff = false;
    let busy = false;

    function syncButtons() {
        if (saveSend) saveSend.disabled = busy || !(send && send.checked && !send.disabled);
    }

    function syncFields() {
        let otherThanMarkup = false;
        form.querySelectorAll('[data-be-field]').forEach((section) => {
            const tick = section.querySelector('.be-field__tick');
            const on = !!(tick && tick.checked);
            section.classList.toggle('is-on', on);
            if (tick) tick.setAttribute('aria-expanded', on ? 'true' : 'false');
            if (on && section.getAttribute('data-be-field') !== 'markup') otherThanMarkup = true;
        });
        if (otherThanMarkup && send && !send.disabled && !sendTouched && !sendAutoOff) {
            sendAutoOff = true;
            send.checked = false;
        }
        const brandOn = !!form.querySelector('[data-be-field="brand"] .be-field__tick:checked');
        const op = form.querySelector('[data-be-brand-op]');
        const pick = form.querySelector('[data-be-brand-pick]');
        if (op && pick) {
            pick.hidden = op.value !== 'set';
            if (brandOn && op.value === 'set' && pick.hasAttribute('data-be-combo') && !pick.hasAttribute('data-category-combo')) {
                pick.setAttribute('data-category-combo', '');
                initCategoryCombo(pick);
            }
        }
        syncButtons();
    }

    function refresh() {
        const run = (seq += 1);
        box.setAttribute('aria-busy', 'true');
        const body = new FormData(form);
        postForm(previewUrl, body).then((answer) => {
            if (run !== seq) return;
            box.setAttribute('aria-busy', 'false');
            if (answer.denied) return;
            if (!answer.ok || !answer.data || !answer.data.ok) {
                box.classList.add('is-stale');
                sayInPreview(box, firstError(answer.data));
                return;
            }
            const oldTick = box.querySelector('[data-be-below-tick]');
            const keep = oldTick && oldTick.checked ? oldTick.getAttribute('data-below') : null;
            box.classList.remove('is-stale');
            swapPreview(box, answer.data.html);
            const newTick = box.querySelector('[data-be-below-tick]');
            if (newTick && keep !== null && newTick.getAttribute('data-below') === keep) newTick.checked = true;
            if (dock && answer.data.dock) dock.textContent = answer.data.dock;
            syncButtons();
        }, () => {
            if (run !== seq) return;
            box.setAttribute('aria-busy', 'false');
            box.classList.add('is-stale');
            sayInPreview(box, 'Could not reach the server to refresh the preview.');
        });
    }

    function later() {
        window.clearTimeout(timer);
        timer = window.setTimeout(refresh, 350);
    }

    form.addEventListener('change', (e) => {
        if (e.target === send) {
            sendTouched = true;
            syncButtons();
            return;
        }
        if (e.target.matches('[data-be-below-tick]')) return;
        syncFields();
        later();
    });
    form.addEventListener('input', (e) => {
        if (e.target.matches('input[type="number"], input[name^="attributes"]')) later();
    });
    form.addEventListener('attributes:loaded', later);

    form.addEventListener('submit', (e) => {
        e.preventDefault();
        if (busy) return;
        busy = true;
        buttons.forEach((b) => { b.disabled = true; });
        box.querySelectorAll('.be-warn--error').forEach((n) => n.remove());
        if (say) say.hidden = true;
        const body = new FormData(form);
        if (e.submitter && e.submitter.name) body.append(e.submitter.name, e.submitter.value);
        postForm(form.action, body).then((answer) => {
            if (!answer.ok || !answer.data || !answer.data.ok) {
                busy = false;
                buttons.forEach((b) => { b.disabled = false; });
                syncButtons();
                if (answer.denied) return;
                if (say) {
                    say.textContent = firstError(answer.data);
                    say.hidden = false;
                }
                return;
            }
            if (answer.data.run && startRun) {
                startRun(answer.data);
                return;
            }
            window.location.assign(answer.data.redirect);
        }, () => {
            busy = false;
            buttons.forEach((b) => { b.disabled = false; });
            syncButtons();
            if (say) {
                say.textContent = 'Could not reach the server. Nothing was saved.';
                say.hidden = false;
            }
        });
    });

    syncFields();
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('form[data-bulk-edit]').forEach(init);
});
