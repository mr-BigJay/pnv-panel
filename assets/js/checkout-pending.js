const pendingCheckout = document.getElementById('pendingCheckoutPanel');
if(pendingCheckout){
    showStep(2);
    const orderId = pendingCheckout.dataset.order;
    if(orderId){
        const checkStatus = function(){
            fetch('instant-pay-api.php?action=status&id=' + encodeURIComponent(orderId), {
                credentials: 'same-origin', cache: 'no-store'
            })
            .then(function(response){ return response.json(); })
            .then(function(data){
                if(!data.ok || !data.item){
                    pendingCheckout.querySelector('[role="status"]').textContent =
                        'وضعیت درخواست تغییر کرده است. وضعیت تازه را از داشبورد بررسی کنید.';
                    return;
                }
                const item = data.item;
                if(item.status === 'paid'){
                    fillResult(item);
                    showStep(3);
                    window.scrollTo(0, 0);
                    return;
                }
                if(['failed', 'cancelled', 'payment_received_provision_failed'].includes(item.status)){
                    pendingCheckout.querySelector('[role="status"]').textContent =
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
