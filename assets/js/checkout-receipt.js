(() => {
    const scope = document.currentScript?.dataset.owner;
    const prefix = 'pnv.receipt.' + scope + '.';
    const pending = new Map();
    const active = new Set();

    async function send(key, entry) {
        if (active.has(key)) return;
        active.add(key);
        const abort = new AbortController();
        const timeout = setTimeout(()=>abort.abort(),6000);
        try {
            const {id,kind,event} = entry;
            const response = await fetch('checkout-receipt.php', {
                method:'POST', credentials:'same-origin', keepalive:true,
                headers:{'X-Checkout-Receipt':'1'},
                body:new URLSearchParams({id,kind,event}), signal:abort.signal
            });
            if ([204,400,404].includes(response.status)) {
                pending.delete(key);
                if (scope) localStorage.removeItem(key);
            }
        } catch (_) { /* Retry without delaying navigation. */ }
        finally { clearTimeout(timeout); active.delete(key); }
    }

    function flush() {
        try {
            if (scope) for (const key of Object.keys(localStorage)) {
                if (!key.startsWith(prefix)) continue;
                const entry = JSON.parse(localStorage.getItem(key));
                if (entry?.until > Date.now()) pending.set(key,entry);
                else localStorage.removeItem(key);
            }
        } catch (_) { /* Storage may be disabled. */ }
        const work = [];
        for (const [key,entry] of pending) {
            if (entry.until > Date.now()) work.push(send(key,entry));
            else pending.delete(key);
        }
        return Promise.all(work);
    }
    function report(id,kind,event) {
        const key = prefix + id + '.' + kind + '.' + event;
        const entry = {id,kind,event,until:Date.now()+48*3600000};
        pending.set(key,entry);
        try { if (scope) localStorage.setItem(key,JSON.stringify(entry)); } catch (_) {}
        send(key,entry);
        for (const delay of [1500,8000,30000]) setTimeout(()=>{
            if (pending.has(key)) send(key,entry);
        },delay);
    }
    window.checkoutReceiptReady = flush();
    for (const name of ['online','pageshow']) window.addEventListener(name,flush);
    document.addEventListener('visibilitychange',()=>{ if (!document.hidden) flush(); });

    let dispose;
    window.trackCheckoutReceipt = (order, kind, dialog = null) => {
        if (dispose) dispose();
        const step = dialog || document.getElementById('step3');
        const message = step?.querySelector('.resultSuccessText');
        if (!message || !order?.id || order.status !== 'paid') return;
        const id = order.id;
        let timer, since;
        const resetVisibility = () => { since = null; };
        document.addEventListener('visibilitychange', resetVisibility);
        const stopWatching = () => {
            clearInterval(timer);
            timer = null;
            document.removeEventListener('visibilitychange', resetVisibility);
        };
        // Leave the return listener active after the display timer finishes.
        const back = dialog?.querySelector('[data-ack]') || document.querySelector('.topBar a.userBack');
        const onReturn = e => {
            if (!e.isTrusted || e.defaultPrevented || !step.classList.contains('is-active')
                || !message.isConnected || !dialog && back.getAttribute('href') !== 'dashboard.php') return;
            // Keepalive lets the normal navigation proceed immediately.
            if (timer && visible()) {
                stopWatching();
                report(id,kind,'displayed');
            }
            report(id,kind,'returned');
        };
        back?.addEventListener('click', onReturn);
        dispose = () => {
            stopWatching();
            back?.removeEventListener('click', onReturn);
        };

        function visible() {
            if (document.visibilityState !== 'visible' || !step.classList.contains('is-active')) return false;
            for (const selector of ['strong','span']) {
                const part = message.querySelector(selector);
                if (!part?.innerText.trim() || !part.getClientRects().length) return false;
                const style = getComputedStyle(part);
                if (style.visibility !== 'visible' || Number(style.opacity) < 0.9) return false;
            }
            for (let el=message; el; el=el.parentElement) {
                const css = getComputedStyle(el);
                if (css.visibility !== 'visible' || Number(css.opacity) < 0.9) return false;
            }
            const r = message.getBoundingClientRect();
            const v = window.visualViewport;
            const x = v?.offsetLeft || 0, y = v?.offsetTop || 0;
            if (!r.width || !r.height || r.left<x || r.top<y ||
                r.right>x+(v?.width||innerWidth)+1 || r.bottom>y+(v?.height||innerHeight)+1) return false;
            return [0.15,0.5,0.85].every(t => message.contains(document.elementFromPoint(
                r.left+r.width/2, r.top+r.height*t)));
        }
        let last = 0;
        timer = setInterval(() => {
            if (!message.isConnected || !step.classList.contains('is-active')) return dispose();
            const now = performance.now();
            if (now-last > 350 || !visible()) since = null;
            else if (since == null) since = now;
            last = now;
            if (since != null && now-since >= 1000) {
                stopWatching();
                report(id,kind,'displayed');
            }
        },150);
    };
})();
