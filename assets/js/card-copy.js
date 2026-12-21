// Shared by the buy and renewal checkout.
(() => {
    const button = document.getElementById('copyCardBtn');
    const status = document.createElement('span');
    status.setAttribute('role', 'status');
    status.dir = 'rtl';
    button.style.position = 'relative';
    status.style.cssText = 'position:absolute;left:0;bottom:calc(100% + 6px);white-space:nowrap;pointer-events:none;border-radius:10px;padding:4px 10px;font:700 12px OrbitFa,Tahoma,sans-serif;opacity:0;transition:opacity .15s';
    button.append(status);
    let timer, attempt = 0;
    function clear() {
        attempt++;
        clearTimeout(timer);
        status.style.opacity = '0';
        button.style.background = '';
        button.style.color = '';
        button.removeAttribute('data-card-feedback');
        timer = setTimeout(() => { status.textContent = ''; }, 160);
    }
    const number = () => String((selectedCardInput && selectedCardInput.value) ||
        payCardNumber.textContent).replace(/\D+/g, '');
    new MutationObserver(clear).observe(payCardNumber, {childList:true, characterData:true, subtree:true});
    button.addEventListener('click', async () => {
        clear();
        const token = attempt;
        const value = number();
        if (!value) return;
        let ok = false;
        try {
            await navigator.clipboard.writeText(value);
            ok = true;
        } catch {
            if (token !== attempt || number() !== value) return;
            const field = document.createElement('textarea');
            field.value = value;
            field.readOnly = true;
            field.style.cssText = 'position:fixed;top:0;left:0;opacity:0;font-size:16px';
            document.body.append(field);
            try {
                field.select();
                field.setSelectionRange(0, value.length);
                ok = document.execCommand('copy');
            } catch { ok = false; }
            finally { field.remove(); button.focus({preventScroll:true}); }
        }
        if (token !== attempt || number() !== value) return;
        clearTimeout(timer);
        status.style.background = ok ? '#83edab' : '#fee2e2';
        status.style.color = ok ? '#072e19' : '#7f1d1d';
        status.textContent = ok ? '✓ کپی شد' : 'کپی نشد';
        status.style.opacity = '1';
        button.dataset.cardFeedback = ok ? 'ok' : 'error';
        if (ok) {
            button.style.background = '#83edab';
            button.style.color = '#072e19';
        }
        timer = setTimeout(clear, 1150);
    });
})();
