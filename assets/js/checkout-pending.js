const pendingCheckout = document.getElementById('pendingCheckoutPanel');
if(pendingCheckout){
    showStep(2);
    const orderId = pendingCheckout.dataset.order;
    const details = document.getElementById('pendingPaymentDetails');
    const statusText = pendingCheckout.querySelector('[role="status"]');
    const statusTitle = pendingCheckout.querySelector('.instantPayHead');
    let timerId;
    let deadline = details ? Date.now() + Number(details.dataset.remaining) * 1000 : 0;
    function hidePaymentDetails(){
        if(details) details.hidden = true;
        clearInterval(timerId);
    }
    if(details){
        const timer = document.getElementById('pendingPaymentTimer');
        timerId = setInterval(function(){
            const seconds = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
            timer.textContent = formatRemain(seconds);
            if(!seconds){
                hidePaymentDetails();
                statusTitle.textContent = 'مهلت پرداخت به پایان رسید';
                statusText.textContent = 'اگر واریز کرده‌اید، منتظر بررسی پرداخت بمانید.';
            }
        }, 1000);
    }
    if(orderId){
        const checkStatus = function(){
            fetch('instant-pay-api.php?action=status&id=' + encodeURIComponent(orderId), {
                credentials: 'same-origin', cache: 'no-store'
            })
            .then(function(response){ return response.json(); })
            .then(function(data){
                if(!data.ok || !data.item){
                    hidePaymentDetails();
                    statusText.textContent =
                        'وضعیت درخواست تغییر کرده است. وضعیت تازه را از داشبورد بررسی کنید.';
                    return;
                }
                const item = data.item;
                if(details && item.status !== 'waiting'){
                    hidePaymentDetails();
                    if(['payment_received', 'processing'].includes(item.status)){
                        statusTitle.textContent = 'پرداخت در انتظار تأیید';
                        statusText.textContent = 'واریز ثبت شد و تمدید در حال انجام است.';
                    }else if(item.status === 'expired'){
                        statusTitle.textContent = 'مهلت پرداخت به پایان رسید';
                        statusText.textContent = 'اگر واریز کرده‌اید، منتظر بررسی پرداخت بمانید.';
                    }
                }
                if(item.status === 'paid'){
                    fillResult(item);
                    showStep(3);
                    window.scrollTo(0, 0);
                    return;
                }
                if(['failed', 'cancelled', 'payment_received_provision_failed'].includes(item.status)){
                    hidePaymentDetails();
                    statusText.textContent =
                        'وضعیت پرداخت نیاز به پیگیری دارد. لطفاً با پشتیبانی تماس بگیرید.';
                    return;
                }
                setTimeout(checkStatus, 3000);
            })
            .catch(function(){ setTimeout(checkStatus, 5000); });
        };
        checkStatus();
    }
}
