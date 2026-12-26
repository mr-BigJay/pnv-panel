const pendingCheckout = document.getElementById('pendingCheckoutPanel');
if(pendingCheckout){
    showStep(2);
    const orderId = pendingCheckout.dataset.order;
    const details = document.getElementById('pendingPaymentDetails');
    const statusText = pendingCheckout.querySelector('[role="status"]');
    const statusTitle = pendingCheckout.querySelector('.instantPayHead');
    const originalPayment = planSummary.parentElement;
    const saved = JSON.parse(pendingCheckout.dataset.checkout || 'null');
    if(saved && details){
        const plan = plansData.find(entry => entry.value === saved.plan_value);
        const account = saved.subname || (saved.sub && typeof resolveSubDisplayName === 'function'
            ? resolveSubDisplayName(saved.sub) : '');
        planSummary.classList.add('is-visible');
        if(plan){
            const extra = account ? '<div class="planSummaryExtra">اکانت: <b>' +
                escapeHtml(account) + '</b></div>' : '';
            planSummary.innerHTML = renderPlanSummaryHtml(plan, plan.category, extra);
        }else{
            planSummary.textContent = saved.plan;
        }
        const card = cardsData.find(entry => entry.card === saved.card) || {};
        selectCardMeta(Object.assign({}, card, {card: saved.card, name: saved.card_name}));
        cardTabs.classList.add('is-hidden');
        renderPay(saved);
        originalPayment.hidden = false;
        pendingCheckout.hidden = true;
    }
    let timerId;
    let deadline = details ? Date.now() + Number(details.dataset.remaining) * 1000 : 0;
    function hidePaymentDetails(){
        if(details) details.hidden = true;
        instantPay.hidden = true;
        pendingCheckout.hidden = false;
        if(saved){
            originalPayment.hidden = true;
        }
        clearInterval(timerId);
    }
    if(details){
        const timer = document.getElementById('pendingPaymentTimer');
        timerId = setInterval(function(){
            const seconds = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
            timer.textContent = formatRemain(seconds);
            if(saved) orbit.tick();
            if(!seconds){
                hidePaymentDetails();
                statusTitle.textContent = 'مهلت پرداخت به پایان رسید';
                statusText.textContent = 'اگر واریز کرده‌اید، منتظر بررسی پرداخت بمانید.';
            }
        }, 1000);
    }
    if(orderId){
        let retryTimer,checking=false;
        let handedOff=false;
        const resume=()=>{ if(!handedOff && !document.hidden) checkStatus(); };
        const checkStatus=async function(){
            if(checking)return;
            clearTimeout(retryTimer);
            checking=true;
            const host=instantPay.hidden?pendingCheckout:instantPay;
            try{
                const item=await checkoutStatus(orderId);
                checkoutNotice(host,'');
                if(['payment_received','processing','paid'].includes(item.status)){
                    clearInterval(timerId);
                    if(details)details.hidden=true;
                    pendingCheckout.hidden=true;
                    if(saved) originalPayment.hidden=false;
                    else step2.appendChild(instantPay);
                    handedOff=true;
                    renderPay(item);
                    startPayWatchers(item.id);
                    return;
                }
                if(['failed','cancelled','payment_received_provision_failed'].includes(item.status)){
                    hidePaymentDetails();
                    if(item.status==='payment_received_provision_failed') retryTimer=setTimeout(checkStatus,15000);
                    statusText.textContent='وضعیت درخواست نیاز به پیگیری دارد.';
                    checkoutNotice(pendingCheckout,'در صورت واریز، دوباره پرداخت نکنید. کد پیگیری '+(item.code||''));
                    return;
                }
                if(item.status==='expired'){
                    hidePaymentDetails();
                    statusTitle.textContent='مهلت پرداخت به پایان رسید';
                    statusText.textContent='در صورت واریز، منتظر بررسی بمانید و دوباره پرداخت نکنید.';
                }
                retryTimer=setTimeout(checkStatus,3000);
            }catch(error){
                checkoutNotice(host,checkoutIssue(error),checkStatus);
                retryTimer=setTimeout(checkStatus,5000);
            }finally{checking=false}
        };
        document.addEventListener('visibilitychange',resume);
        for(const name of ['pageshow','focus','online']) window.addEventListener(name,resume);
        checkStatus();
    }
}
