// One instance per checkout. A positive server result and three visible
// seconds of processing are both required before leaving step two.
function createPaymentOrbit(root, windowSeconds, getOrder) {
    const button = root.querySelector('#copyAmountBtn');
    const label = button.querySelector('span');
    const amount = root.querySelector('#instantAmount');
    const timer = root.querySelector('#instantTimer');
    const ring = root.querySelector('.payOrbit');
    let feedback, generation = 0, orderId, deadline = 0, frame;
    let visibleMs = 0, lastFrame = null, finish = null;
    document.addEventListener('visibilitychange', () => { lastFrame = null; });

    function clearFeedback() {
        generation++;
        clearTimeout(feedback);
        delete button.dataset.feedback;
        label.textContent = 'کپی مبلغ';
    }
    function fallback(value) {
        const input = document.createElement('textarea');
        input.value = value;
        input.readOnly = true;
        input.style.cssText = 'position:fixed;opacity:0;top:0;left:0;font-size:16px';
        document.body.appendChild(input);
        try {
            input.select();
            input.setSelectionRange(0, value.length);
            return document.execCommand('copy');
        } catch { return false; }
        finally { input.remove(); button.focus({preventScroll:true}); }
    }
    button.addEventListener('click', async () => {
        const item = getOrder();
        if (!item || item.status !== 'waiting' || Date.now() >= deadline || button.disabled) return;
        const value = String(item.amount);
        if (!/^[0-9]+$/.test(value)) return;
        clearFeedback();
        const token = generation;
        let ok;
        try { await navigator.clipboard.writeText(value); ok = true; }
        catch { ok = fallback(value); }
        if (token !== generation || button.disabled) return;
        button.dataset.feedback = ok ? 'ok' : 'error';
        label.textContent = ok ? 'کپی شد' : 'کپی نشد';
        feedback = setTimeout(clearFeedback, 1150);
    });

    function reset() {
        clearFeedback();
        cancelAnimationFrame(frame);
        root.removeAttribute('data-busy');
        button.disabled = true;
        orderId = lastFrame = finish = null;
        visibleMs = deadline = 0;
    }
    function clock(seconds) {
        const fraction = Math.max(0, Math.min(1, seconds / (windowSeconds || 1800)));
        ring.style.setProperty('--elapsed', 1 - fraction);
        ring.style.setProperty('--angle', (360 * fraction) + 'deg');
        timer.textContent = formatRemain(seconds);
        if (seconds <= 0) button.disabled = true;
    }
    function tick() {
        const item = getOrder();
        if (item && item.status === 'waiting') {
            item.remaining = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
            clock(item.remaining);
        }
    }
    function advance(now) {
        if (!root.hasAttribute('data-busy')) return;
        if (!document.hidden && root.getClientRects().length) {
            if (lastFrame !== null) visibleMs += now - lastFrame;
            lastFrame = now;
        } else lastFrame = null;
        if (visibleMs < 3000) frame = requestAnimationFrame(advance);
        else complete();
    }
    function complete() {
        const item = getOrder();
        if (finish && visibleMs >= 3000 && item && item.id === orderId && item.status === 'paid') {
            const done = finish;
            finish = null;
            done(item);
        }
    }
    function update(item) {
        if (orderId !== item.id) { reset(); orderId = item.id; }
        if (['payment_received','processing','paid'].includes(item.status)) {
            if (!root.hasAttribute('data-busy')) {
                clearFeedback();
                button.disabled = true;
                root.setAttribute('data-busy','');
                frame = requestAnimationFrame(advance);
            }
            return;
        }
        if (root.hasAttribute('data-busy')) reset();
        deadline = Date.now() + (Number(item.remaining) || 0) * 1000;
        const valid = /^[1-9][0-9]*$/.test(String(item.amount));
        const text = valid ? String(item.amount).replace(/\B(?=(\d{3})+(?!\d))/g, ',') : '—';
        if (amount.textContent !== text) clearFeedback();
        amount.textContent = text;
        amount.style.setProperty('--fit', (110 / text.length) + 'cqw');
        button.disabled = !valid || item.status !== 'waiting';
        clock(item.status === 'waiting' ? Number(item.remaining) || 0 : 0);
    }
    reset();
    return {reset, update, tick, paid(callback) { finish = callback; complete(); }};
}
