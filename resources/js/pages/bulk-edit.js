function csrf() {
    return document.querySelector('meta[name="csrf-token"]')?.content || '';
}

function postForm(url, body) {
    return fetch(url, {
        method: 'POST',
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
        body,
    }).then((r) => r.json().then((data) => ({ ok: r.ok, status: r.status, data }), () => ({ ok: false, status: r.status, data: null })));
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
    warn.className = 'be-warn be-warn--bad';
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
        modal.classList.add('active');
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

    function drive(stepUrl, stopUrl) {
        const url = stopAsked ? stopUrl : stepUrl;
        postForm(url, new FormData()).then((answer) => {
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
        stop.disabled = false;
        draw('running', data.run.done + ' of ' + data.run.total + ' done');
        drive(data.step_url, data.stop_url);
    };
}

function init(form) {
    const root = form.closest('.be-page') || document;
    const box = form.querySelector('[data-be-preview]');
    const below = form.querySelector('[data-be-below]');
    const belowTick = form.querySelector('[data-be-below-tick]');
    const send = form.querySelector('[data-be-send]');
    const saveOnly = form.querySelector('[data-be-save-only]');
    const saveLabel = form.querySelector('[data-be-save-label]');
    const say = form.querySelector('[data-be-say]');
    const buttons = Array.from(form.querySelectorAll('button[type="submit"]'));
    const previewUrl = form.getAttribute('data-preview-url');
    const startRun = initRun(root, form);
    let seq = 0;
    let timer = null;
    let sendTouched = false;
    let busy = false;

    function syncButtons() {
        const sending = !!(send && send.checked && !send.disabled);
        if (saveOnly) saveOnly.hidden = !sending;
        if (saveLabel) saveLabel.textContent = sending ? 'Save and send' : 'Save';
    }

    function syncFields() {
        form.querySelectorAll('[data-be-field]').forEach((section) => {
            const tick = section.querySelector('.be-field__tick');
            section.classList.toggle('is-on', !!(tick && tick.checked));
        });
        const op = form.querySelector('[data-be-brand-op]');
        const pick = form.querySelector('[data-be-brand-pick]');
        if (op && pick) pick.hidden = op.value !== 'set';
    }

    function refresh() {
        const run = (seq += 1);
        box.setAttribute('aria-busy', 'true');
        const body = new FormData(form);
        postForm(previewUrl, body).then((answer) => {
            if (run !== seq) return;
            box.setAttribute('aria-busy', 'false');
            if (!answer.ok || !answer.data || !answer.data.ok) {
                sayInPreview(box, firstError(answer.data));
                return;
            }
            swapPreview(box, answer.data.html);
            if (below) {
                below.hidden = !(answer.data.below_cost > 0);
                if (below.hidden && belowTick) belowTick.checked = false;
            }
            if (send && !send.disabled && !sendTouched) {
                send.checked = !!answer.data.markup_only;
            }
            syncButtons();
        }, () => {
            if (run !== seq) return;
            box.setAttribute('aria-busy', 'false');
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
        if (e.target === belowTick) return;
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
        if (say) say.hidden = true;
        const body = new FormData(form);
        if (e.submitter && e.submitter.name) body.append(e.submitter.name, e.submitter.value);
        postForm(form.action, body).then((answer) => {
            if (!answer.ok || !answer.data || !answer.data.ok) {
                busy = false;
                buttons.forEach((b) => { b.disabled = false; });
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
            if (say) {
                say.textContent = 'Could not reach the server. Nothing was saved.';
                say.hidden = false;
            }
        });
    });

    syncFields();
    syncButtons();
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('form[data-bulk-edit]').forEach(init);
});
