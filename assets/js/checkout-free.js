// Loaded by both checkout pages. Only the server can authorize a zero balance.
const freeRequests = new Map();
async function redeemFreePlan(type, target){
    if(payCreateInFlight) return;
    const code = couponCodeInput.value.trim();
    const key = JSON.stringify([type, planSelect.value, target, code.toUpperCase()]);
    const body = new URLSearchParams({action:'redeem_free', type, plan:planSelect.value, coupon_code:code});
    body.set(type === 'خرید' ? 'subname' : 'sub', target);
    if(!freeRequests.has(key)){
        const bytes = crypto.getRandomValues(new Uint8Array(16));
        freeRequests.set(key, Array.from(bytes,b=>b.toString(16).padStart(2,'0')).join(''));
    }
    body.set('request_id',freeRequests.get(key));
    payCreateInFlight = true;
    step1.inert = true;
    toStep2Btn.disabled = true;
    toStep2Btn.textContent = 'در حال ثبت سفارش رایگان…';
    couponResult.setAttribute('role','status');
    try{
        const response = await checkoutPost('instant-pay-api.php',{
            method:'POST',credentials:'same-origin',headers:{'X-PNV-Checkout':'free'},body
        });
        const data = await response.json();
        const item = data.item;
        if(!response.ok || !data.ok || item?.status !== 'paid' || item.amount !== 0){
            couponResult.className = 'couponResult is-error';
            couponResult.textContent = data.error || 'تحویل سفارش تایید نشد. مبلغی واریز نکنید.';
            return;
        }
        stopPayWatchers();
        currentPay = item;
        showStep(3);
        fillResult(item);
        const reserved = item.renew_outcome === 'reserved';
        if(reserved){
            const title = document.getElementById('resultSuccessTitle');
            if(title) title.textContent = 'تمدید رایگان شما رزرو شد';
        }
        window.trackCheckoutReceipt?.(item, type==='خرید' ? 'purchase' : reserved ? 'reserved' : 'renewal');
        window.scrollTo({top:0,behavior:'smooth'});
    }catch(error){
        couponResult.className = 'couponResult is-error';
        couponResult.textContent = 'نتیجه دریافت نشد. مبلغی واریز نکنید. برای بررسی همین درخواست، دوباره روی دکمه بزنید.';
    }finally{
        step1.inert = false;
        payCreateInFlight = false;
        updateContinueState();
    }
}
