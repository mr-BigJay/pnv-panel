(() => {
    let dispose;
    window.trackCheckoutReceipt = (order, kind) => {
        if (dispose) dispose();
        const step = document.getElementById('step3');
        const message = step?.querySelector('.resultSuccessText');
        if (!message || !order?.id || order.status !== 'paid') return;
        const id = order.id;
        let timer, since;
        const resetVisibility = () => { since = null; };
        document.addEventListener('visibilitychange', resetVisibility);
        const stopWatching = () => {
            clearInterval(timer);
            document.removeEventListener('visibilitychange', resetVisibility);
        };
        // Leave the return listener active after the display timer finishes.
        const back = document.querySelector('.topBar a.userBack');
        const onReturn = e => {
            if (!e.isTrusted || e.defaultPrevented || !step.classList.contains('is-active')
                || !message.isConnected || back.getAttribute('href') !== 'dashboard.php') return;
            // Keepalive lets the normal navigation proceed immediately.
            report('returned');
        };
        back?.addEventListener('click', onReturn);
        dispose = () => {
            stopWatching();
            back?.removeEventListener('click', onReturn);
        };

        async function report(event) {
            for (const delay of [0, 1200, 3500]) {
                if (delay) await new Promise(resolve => setTimeout(resolve,delay));
                const abort = new AbortController();
                const timeout = setTimeout(()=>abort.abort(),6000);
                try {
                    const response = await fetch('checkout-receipt.php', {
                        method:'POST', credentials:'same-origin', keepalive:true,
                        headers:{'X-Checkout-Receipt':'1'},
                        body:new URLSearchParams({id, kind, event}), signal:abort.signal
                    });
                    if (response.status === 204) return true;
                    if (response.status >= 400 && response.status < 500) break;
                } catch (_) { /* A missing report must never block access to the subscription. */ }
                finally { clearTimeout(timeout); }
            }
            return false;
        }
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
                report('displayed');
            }
        },150);
    };
})();
