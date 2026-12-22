(() => {
    let dispose;
    window.trackCheckoutReceipt = (order, kind) => {
        if (dispose) dispose();
        const step = document.getElementById('step3');
        const message = step?.querySelector('.resultSuccessText');
        if (!message || !order?.id || order.status !== 'paid') return;
        const id = order.id;
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'orbitLink';
        button.style.cssText = 'background:transparent;color:#a1fbd0;border:1px solid #38805d;font-family:inherit;cursor:pointer';
        button.textContent = 'متوجه شدم';
        message.after(button);
        let timer, since, stopped = false;
        const resetVisibility = () => { since = null; };
        document.addEventListener('visibilitychange', resetVisibility);
        const stopWatching = () => {
            clearInterval(timer);
            document.removeEventListener('visibilitychange', resetVisibility);
        };
        dispose = () => { stopped = true; stopWatching(); button.remove(); };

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
        button.onclick = async () => {
            if (button.disabled || stopped) return;
            button.disabled = true;
            button.textContent = 'در حال ثبت…';
            const ok = await report('acknowledged');
            button.textContent = ok ? '✓ پیام را تأیید کردید' : 'ثبت پاسخ نشد • تلاش دوباره';
            button.disabled = ok;
        };
        function visible() {
            if (document.visibilityState !== 'visible' || !step.classList.contains('is-active')) return false;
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
            if (!button.isConnected || !step.classList.contains('is-active')) return dispose();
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
