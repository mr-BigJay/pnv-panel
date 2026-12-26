(() => {
    const owner = document.currentScript.dataset.owner;
    const dialog = document.getElementById('checkoutResult');
    if (!dialog?.showModal || !owner) return;
    const labels = {
        purchase:['خرید با موفقیت انجام شد','اشتراک شما ساخته شد.'],
        renewal:['تمدید با موفقیت انجام شد','پلن جدید روی اشتراک شما اعمال شد.'],
        reserved:['پرداخت تایید شد و پلن شما رزرو شد','چون اشتراک فعلی هنوز زمان و حجم دارد، پلن جدید بلافاصله پس از پایان حجم یا زمان آن به‌صورت خودکار فعال می‌شود.']
    };
    const seen = new Set();
    let queue = [], loading = false;
    function next() {
        if (document.hidden || dialog.open || !queue.length || document.querySelector('dialog[open]')) return;
        const item = queue.shift();
        const [title,detail] = labels[item.kind];
        dialog.querySelector('strong').textContent = title;
        dialog.querySelector('span').textContent = item.kind === 'reserved' && item.queued
            ? 'پلن جدید به انتهای صف رزرو اضافه شد و پس از پایان حجم یا زمان پلن قبلی به‌صورت خودکار فعال می‌شود.'
            : detail;
        dialog.querySelector('p').textContent = item.plan;
        dialog.querySelector('small').textContent = item.date + ' · کد پیگیری ' + item.code;
        dialog.classList.add('is-active');
        dialog.showModal();
        seen.add(item.id);
        window.trackCheckoutReceipt?.({...item,status:'paid'},item.kind,dialog);
    }
    dialog.querySelector('[data-ack]').addEventListener('click',e=>{
        if (e.isTrusted) setTimeout(()=>dialog.close(),0);
    });
    dialog.addEventListener('close',()=>{
        dialog.classList.remove('is-active');
        next();
    });
    async function refresh() {
        if (loading || document.hidden || dialog.open) return;
        loading = true;
        const abort = new AbortController();
        const timer = setTimeout(()=>abort.abort(),12000);
        try {
            await window.checkoutReceiptReady;
            const response = await fetch('checkout-results.php',{
                headers:{'X-Checkout-Receipt':'1','X-Checkout-Owner':owner},
                cache:'no-store', credentials:'same-origin', signal:abort.signal
            });
            if (!response.ok) return;
            queue = (await response.json()).filter(item=>!seen.has(item.id));
            next();
        } catch (_) { /* Retry on reconnect or the next visible refresh. */ }
        finally { clearTimeout(timer); loading = false; }
    }
    for (const name of ['pageshow','online']) window.addEventListener(name,refresh);
    document.addEventListener('visibilitychange',refresh);
    setInterval(refresh,60000);
    refresh();
})();
