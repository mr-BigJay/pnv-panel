"""Selective payment fixes. Dry run by default. No order data is modified."""
import argparse, fcntl, hashlib, json, os, shutil, subprocess, tempfile
from pathlib import Path

PATCHES = {
  "admin/payments.php": [
    "ec1eb14a6cc36cef55c857d623a63acc2e3390f7f91a50cc05a73f2afabc74b7",
    [
      [
        "        }\n\n        $_SESSION['payment_message'] = 'پرداخت تایید و اشتراک ساخته شد: ' . ($result['link'] ?? '');\n        header('Location: ' . pnvAdminUrl('index.php?page=payments&per=' . $redirectPer));\n",
        "        }\n\n        if(function_exists('instantPaySyncPaidFromConfirmedCsv')){\n            $sync = instantPaySyncPaidFromConfirmedCsv($index);\n            if(empty($sync['ok'])){\n                $_SESSION['payment_error'] = 'اشتراک ساخته شد اما وضعیت سفارش همگام نشد. دوباره تایید نکنید.';\n                header('Location: ' . pnvAdminUrl('index.php?page=payments&per=' . $redirectPer));\n                exit;\n            }\n        }\n        $_SESSION['payment_message'] = 'پرداخت تایید و اشتراک ساخته شد: ' . ($result['link'] ?? '');\n        header('Location: ' . pnvAdminUrl('index.php?page=payments&per=' . $redirectPer));\n"
      ]
    ]
  ],
  "admin/renews.php": [
    "6a0204435983784bb6f212482794b4bda979924049d4f4bca4cfa3eb5c2a4ed3",
    [
      [
        "}\n\nif(isset($payments[$index])){\n\n$payments[$index][6]='تایید شد';\n$payments[$index][7]=$link;\n\n}\n\n$fp=fopen($paymentsFile,'w');\n\nforeach($payments as $p){\nfputcsv($fp,$p);\n}\n\nfclose($fp);\n\n$_SESSION['payment_message'] = 'تمدید تایید شد';\n$_SESSION['payment_message_detail'] = $link;\nheader('Location: ' . pnvAdminUrl('index.php?page=renews'));\nexit;\n",
        "}\n\n$_SESSION['payment_error'] = 'اتصال به پنل تمدید فعال نیست. تایید انجام نشد. وضعیت واریز و اشتراک را بررسی کنید.';\nheader('Location: ' . pnvAdminUrl('index.php?page=renews'));\nexit;\n"
      ]
    ]
  ],
  "assets/js/checkout-pending.js": [
    "bbb2fdb8c95ab5a485a21a583cb134ae074dc626eabce2f2294dece32669b1f6",
    [
      [
        "    }\n    if(orderId){\n        const checkStatus = function(){\n            fetch('instant-pay-api.php?action=status&id=' + encodeURIComponent(orderId), {\n                credentials: 'same-origin', cache: 'no-store'\n            })\n            .then(function(response){ return response.json(); })\n            .then(function(data){\n                if(!data.ok || !data.item){\n                    hidePaymentDetails();\n                    statusText.textContent =\n                        'وضعیت درخواست تغییر کرده است. وضعیت تازه را از داشبورد بررسی کنید.';\n                    return;\n                }\n                const item = data.item;\n                if(item.id !== orderId) return;\n                if(['payment_received','processing','paid'].includes(item.status)){\n                    clearInterval(timerId);\n                    if(details) details.hidden = true;\n                    pendingCheckout.hidden = true;\n                    if(saved) originalPayment.hidden = false;\n                    else step2.appendChild(instantPay);\n                    renderPay(item);\n                    if(item.status !== 'paid') setTimeout(checkStatus, 3000);\n                    return;\n                }\n                if(details && item.status !== 'waiting'){\n                    hidePaymentDetails();\n                    if(item.status === 'expired'){\n                        statusTitle.textContent = 'مهلت پرداخت به پایان رسید';\n                        statusText.textContent = 'اگر واریز کرده‌اید، منتظر بررسی پرداخت بمانید.';\n                    }\n                }\n                if(['failed', 'cancelled', 'payment_received_provision_failed'].includes(item.status)){\n                    hidePaymentDetails();\n                    statusText.textContent =\n                        'وضعیت پرداخت نیاز به پیگیری دارد. لطفاً با پشتیبانی تماس بگیرید.';\n                    return;\n                }\n                setTimeout(checkStatus, 3000);\n            })\n            .catch(function(){ setTimeout(checkStatus, 5000); });\n        };\n        checkStatus();\n",
        "    }\n    if(orderId){\n        let retryTimer,checking=false;\n        const checkStatus=async function(){\n            if(checking)return;\n            clearTimeout(retryTimer);\n            checking=true;\n            const host=instantPay.hidden?pendingCheckout:instantPay;\n            try{\n                const item=await checkoutStatus(orderId);\n                checkoutNotice(host,'');\n                if(['payment_received','processing','paid'].includes(item.status)){\n                    clearInterval(timerId);\n                    if(details)details.hidden=true;\n                    pendingCheckout.hidden=true;\n                    if(saved) originalPayment.hidden=false;\n                    else step2.appendChild(instantPay);\n                    renderPay(item);\n                    startPayWatchers(item.id);\n                    return;\n                }\n                if(['failed','cancelled','payment_received_provision_failed'].includes(item.status)){\n                    hidePaymentDetails();\n                    statusText.textContent='وضعیت درخواست نیاز به پیگیری دارد.';\n                    checkoutNotice(pendingCheckout,'در صورت واریز، دوباره پرداخت نکنید. کد پیگیری '+(item.code||''));\n                    return;\n                }\n                if(item.status==='expired'){\n                    hidePaymentDetails();\n                    statusTitle.textContent='مهلت پرداخت به پایان رسید';\n                    statusText.textContent='در صورت واریز، منتظر بررسی بمانید و دوباره پرداخت نکنید.';\n                }\n                retryTimer=setTimeout(checkStatus,3000);\n            }catch(error){\n                checkoutNotice(host,checkoutIssue(error),checkStatus);\n                retryTimer=setTimeout(checkStatus,5000);\n            }finally{checking=false}\n        };\n        checkStatus();\n"
      ]
    ]
  ],
  "assets/orbit/orbit.js": [
    "69a01008f5c7044832b43e09aa9fee4cc12d2891653a7172c69b41cce7b35c1e",
    [
      [
        "    return {reset, update, tick, paid(callback) { finish = callback; complete(); }};\n}\n",
        "    return {reset, update, tick, paid(callback) { finish = callback; complete(); }};\n}\n\n// Both fresh and resumed checkouts share a bounded status request.\nasync function checkoutStatus(id){\n    const controller = new AbortController();\n    const timeout = setTimeout(()=>controller.abort(), 12000);\n    try {\n        const response = await fetch('instant-pay-api.php?action=status&id='+encodeURIComponent(id), {\n            credentials:'same-origin', cache:'no-store', signal:controller.signal\n        });\n        if(response.status===401) throw new Error('login');\n        if(response.status===404) throw new Error('missing');\n        const data = await response.json();\n        if(!response.ok || !data.ok || !data.item || data.item.id!==id) throw new Error('offline');\n        return data.item;\n    } finally { clearTimeout(timeout); }\n}\nfunction checkoutNotice(root, text, retry){\n    let note = root.querySelector('.payRecovery');\n    if(!note){\n        note = document.createElement('div');\n        note.className='payRecovery';\n        note.setAttribute('role','status');\n        note.style.cssText='padding:12px;line-height:2;font-size:13px;text-align:center;direction:rtl';\n        root.appendChild(note);\n    }\n    note.hidden=!text;\n    note.textContent=text;\n    if(!text)return;\n    const link=document.createElement('a');\n    link.href='support.php';\n    link.textContent='ارتباط با پشتیبانی';\n    link.style.cssText='display:block;color:#a6eac9;text-decoration:underline';\n    note.appendChild(link);\n    if(retry){\n        const button=document.createElement('button');\n        button.type='button';button.className='btnNext';button.textContent='بررسی دوباره وضعیت';\n        button.onclick=retry;note.appendChild(button);\n    }\n}\nfunction checkoutIssue(error){\n    return (error.message==='login'?'نشست شما تمام شد. دوباره وارد پنل شوید.':\n        error.message==='missing'?'سفارش پیدا نشد. از داشبورد پیگیری کنید.':\n        'ارتباط با پنل قطع شده. بررسی خودکار ادامه دارد.')+' اگر واریز کرده‌اید دوباره پرداخت نکنید.';\n}\n\n// Never retry a write automatically after an uncertain network response.\nasync function checkoutPost(url,options){\n    const controller=new AbortController();\n    const timeout=setTimeout(()=>controller.abort(),30000);\n    try{\n        const response=await fetch(url,{...options,signal:controller.signal});\n        const text=await response.text();\n        return {ok:response.ok,status:response.status,text:async()=>text,json:async()=>JSON.parse(text)};\n    }catch(error){\n        throw new Error('پاسخ سرور دریافت نشد. برای بررسی وضعیت، صفحه را دوباره باز کنید. اگر واریز کرده‌اید دوباره پرداخت نکنید.');\n    }finally{clearTimeout(timeout)}\n}\n"
      ]
    ]
  ],
  "buy.php": [
    "17fb4f5ec9d2fdd3d206ac19686de925a9a55ba4a3b1a2e4a0f919f2843dd50c",
    [
      [
        "</div>\n\n<script src=\"assets/orbit/orbit.js?v=1\"></script>\n<script>\nconst plansData = <?php echo json_encode($plansUi, JSON_UNESCAPED_UNICODE); ?>;\n",
        "</div>\n\n<script src=\"assets/orbit/orbit.js?v=2\"></script>\n<script>\nconst plansData = <?php echo json_encode($plansUi, JSON_UNESCAPED_UNICODE); ?>;\n"
      ],
      [
        "}\n\nfunction renderPay(item){\n    currentPay = item;\n    if(payCreating) payCreating.classList.remove('is-visible');\n",
        "}\n\nlet processingSince = 0;\nfunction renderPay(item){\n    checkoutNotice(instantPay,'');\n    if(currentPay?.id!==item.id || !['processing','payment_received'].includes(item.status))processingSince=0;\n    currentPay = item;\n    if(payCreating) payCreating.classList.remove('is-visible');\n"
      ],
      [
        "    const restart = document.getElementById('restartPayBtn');\n    if(restart) restart.hidden = true;\n    if(item.status === 'processing' || item.status === 'payment_received') return;\n    if(item.status === 'payment_received_provision_failed'){\n        stopPayWatchers();\n        instantStatus.hidden = false;\n        instantStatus.textContent = item.provision_error || item.message || 'واریز ثبت شد اما درخواست تکمیل نشد. با پشتیبانی تماس بگیرید.';\n        return;\n    }\n",
        "    const restart = document.getElementById('restartPayBtn');\n    if(restart) restart.hidden = true;\n    if(item.status === 'processing' || item.status === 'payment_received'){\n        processingSince ||= Date.now();\n        if(item.needs_review){\n            checkoutNotice(instantPay,'فاکتور تایید شده اما وضعیت تحویل اشتراک هنوز مشخص نیست. دوباره پرداخت نکنید. کد پیگیری '+(item.code||''));\n        }else if(Date.now()-processingSince>45000 || (item.payment_received_at && Date.now()/1000-item.payment_received_at>45)){\n            checkoutNotice(instantPay,'واریز ثبت شد. تکمیل سفارش بیشتر از معمول طول کشیده. دوباره پرداخت نکنید. کد پیگیری '+(item.code||''));\n        }\n        return;\n    }\n    if(item.status === 'payment_received_provision_failed'){\n        stopPayWatchers();\n        instantStatus.hidden = false;\n        instantStatus.textContent = 'واریز ثبت شد اما تحویل اشتراک تایید نشد.';\n        checkoutNotice(instantPay,'دوباره پرداخت نکنید. کد پیگیری '+(item.code||''));\n        return;\n    }\n"
      ],
      [
        "        stopPayWatchers();\n        orbit.paid(function(confirmed){\n            fillResult(confirmed);\n            showStep(3);\n            window.scrollTo({ top: 0, behavior: 'smooth' });\n        });\n",
        "        stopPayWatchers();\n        orbit.paid(function(confirmed){\n            showStep(3);\n            fillResult(confirmed);\n            window.scrollTo({ top: 0, behavior: 'smooth' });\n        });\n"
      ],
      [
        "}\n\nfunction pollPayStatus(id){\n    const epoch = pollEpoch;\n    fetch('instant-pay-api.php?action=status&id=' + encodeURIComponent(id), {\n        credentials: 'same-origin', cache: 'no-store'\n    })\n    .then(r => r.json())\n    .then(function(data){\n        if(epoch !== pollEpoch || !currentPay || currentPay.id !== id ||\n            !data || !data.ok || !data.item || data.item.id !== id) return;\n        if(instantPay.hasAttribute('data-busy') && ['waiting','expired'].includes(data.item.status)) return;\n        renderPay(data.item);\n    })\n    .catch(function(){});\n}\n\n",
        "}\n\nlet activeCheck = null;\nasync function pollPayStatus(id){\n    const epoch = pollEpoch;\n    if(activeCheck===epoch || document.hidden)return;\n    activeCheck=epoch;\n    try{\n        const item=await checkoutStatus(id);\n        if(epoch!==pollEpoch || currentPay?.id!==id)return;\n        if(instantPay.hasAttribute('data-busy') && ['waiting','expired'].includes(item.status))return;\n        renderPay(item);\n    }catch(error){\n        if(epoch===pollEpoch && currentPay?.id===id){\n            checkoutNotice(instantPay,checkoutIssue(error),()=>pollPayStatus(id));\n        }\n    }finally{\n        if(activeCheck===epoch)activeCheck=null;\n    }\n}\n\n"
      ],
      [
        "            body.set('coupon_code', couponCodeInput.value.trim());\n        }\n        fetch('instant-pay-api.php', {\n            method: 'POST',\n            credentials: 'same-origin',\n",
        "            body.set('coupon_code', couponCodeInput.value.trim());\n        }\n        checkoutPost('instant-pay-api.php', {\n            method: 'POST',\n            credentials: 'same-origin',\n"
      ],
      [
        "        body.set('action', 'cancel');\n        body.set('id', prevId);\n        fetch('instant-pay-api.php', {\n            method: 'POST',\n            credentials: 'same-origin',\n            headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },\n            body: body.toString()\n        }).finally(startCreate);\n    } else {\n        startCreate();\n",
        "        body.set('action', 'cancel');\n        body.set('id', prevId);\n        checkoutPost('instant-pay-api.php', {\n            method: 'POST',\n            credentials: 'same-origin',\n            headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },\n            body: body.toString()\n         }).then(r=>r.json()).then(data=>{\n            if(!data.ok || !data.cancelled) throw new Error();\n            startCreate();\n        }).catch(()=>{\n            payCreateInFlight=false;\n            showPayCreateError('وضعیت سفارش قبلی مشخص نیست. صفحه را دوباره باز کنید و در صورت واریز مجدد پرداخت نکنید.');\n        });\n    } else {\n        startCreate();\n"
      ],
      [
        "</script>\n<?php if($resumeCheckout !== null){ ?>\n<script src=\"assets/js/checkout-pending.js?v=3\"></script>\n<?php } ?>\n</body>\n",
        "</script>\n<?php if($resumeCheckout !== null){ ?>\n<script src=\"assets/js/checkout-pending.js?v=4\"></script>\n<?php } ?>\n</body>\n"
      ]
    ]
  ],
  "instant-pay-api.php": [
    "4c6a4a94c3b028fe15d1c94be7a28c3855c13a21e8ac022e41f14d113d59bce9",
    [
      [
        "\nif($action === 'status'){\n    $id = trim((string)($_GET['id'] ?? $_POST['id'] ?? ''));\n    $item = instantPayGet($id);\n",
        "\nif($action === 'status'){\n    session_write_close();\n    header('Cache-Control: no-store');\n\n    $id = trim((string)($_GET['id'] ?? $_POST['id'] ?? ''));\n    $item = instantPayGet($id);\n"
      ],
      [
        "    // verified provision evidence (no XUI writes or new payment confirmation).\n    if(function_exists('instantPayRecoverConfirmedRenewStatus')){\n        $recovered = instantPayRecoverConfirmedRenewStatus($item);\n\n        if(is_array($recovered)\n",
        "    // verified provision evidence (no XUI writes or new payment confirmation).\n    if(function_exists('instantPayRecoverConfirmedRenewStatus')){\n        $recovered = instantPayRecoverConfirmedRenewStatus($item, $needsReview);\n\n        if(is_array($recovered)\n"
      ],
      [
        "            && ($recovered['status'] ?? '') === 'paid'){\n            $publicItem = $recovered;\n        }\n    }\n",
        "            && ($recovered['status'] ?? '') === 'paid'){\n            $publicItem = $recovered;\n        }elseif(!empty($needsReview)){\n            // Do not invite a second transfer while a confirmed invoice is under review.\n            $publicItem['status']='processing';\n            $publicItem['needs_review']=true;\n        }\n    }\n"
      ]
    ]
  ],
  "instant_pay_lib.php": [
    "a661ef44fe30437254693d30745e7fcf68822d45e997eed2b50e68ed8d63e7fc",
    [
      [
        "\n        $data = json_decode(file_get_contents($path), true);\n        return is_array($data) ? $data : [];\n    }\n\n",
        "\n        $data = json_decode(file_get_contents($path), true);\n        if(!is_array($data)) throw new RuntimeException('Invalid payment store');\n        return $data;\n    }\n\n"
      ],
      [
        "        }\n\n        $written = file_put_contents(instantPayPath(), $json, LOCK_EX);\n\n        return $written !== false && $written >= strlen($json);\n    }\n\n",
        "        }\n\n        $path = instantPayPath();\n        $tmp = $path . '.' . bin2hex(random_bytes(8)) . '.tmp';\n        try{\n            if(file_put_contents($tmp,$json,LOCK_EX)!==strlen($json)) return false;\n            if(!chmod($tmp,0600)) return false;\n            return rename($tmp,$path);\n        }finally{\n            if(is_file($tmp)) @unlink($tmp);\n        }\n    }\n\n"
      ],
      [
        "     */\n    function instantPayPurgeStaleAdminRows($items = null){\n        if($items === null){\n            $items = instantPayExpireDue();\n",
        "     */\n    function instantPayPurgeStaleAdminRows($items = null){\n        return instantPayWithStoreLock(static function() use ($items){\n            return instantPayPurgeStaleAdminRowsLocked($items);\n        });\n    }\n\n    function instantPayPurgeStaleAdminRowsLocked($items = null){\n        if($items === null){\n            $items = instantPayExpireDue();\n"
      ],
      [
        "\n    function instantPayExpireDue($items = null){\n        if($items === null){\n            $items = instantPayLoad();\n",
        "\n    function instantPayExpireDue($items = null){\n        return instantPayWithStoreLock(static function() use ($items){\n            return instantPayExpireDueLocked($items);\n        });\n    }\n\n    function instantPayExpireDueLocked($items = null){\n        if($items === null){\n            $items = instantPayLoad();\n"
      ],
      [
        "     */\n    function instantPayCancelUserWaiting($username, $id = null, $items = null){\n        $username = trim((string)$username);\n        $id = $id !== null ? trim((string)$id) : null;\n",
        "     */\n    function instantPayCancelUserWaiting($username, $id = null, $items = null){\n        return instantPayWithStoreLock(static function() use ($username, $id, $items){\n            return instantPayCancelUserWaitingLocked($username, $id, $items);\n        });\n    }\n\n    function instantPayCancelUserWaitingLocked($username, $id = null, $items = null){\n        $username = trim((string)$username);\n        $id = $id !== null ? trim((string)$id) : null;\n"
      ],
      [
        "     */\n    function instantPayRenewOrderBindsCsv(array $item, array $row){\n        if(trim((string)($item['type'] ?? '')) !== 'تمدید'\n            || trim((string)($row[9] ?? '')) !== 'تمدید'\n            || !instantPayInstantOrderMatchesCsvRow($item, $row)){\n            return false;\n",
        "     */\n    function instantPayRenewOrderBindsCsv(array $item, array $row){\n        return ($item['type']??'')==='تمدید' && instantPayOrderBindsCsv($item,$row);\n    }\n\n    function instantPayOrderBindsCsv(array $item, array $row){\n        if(!in_array($item['type']??'', ['خرید','تمدید'], true)\n            || ($row[9]??'') !== $item['type']\n            || ($item['type']==='خرید' && trim($row[1]??'')!==trim($item['subname']??''))\n            || ($item['type']==='تمدید' && rtrim(trim($row[1]??''),'/')!==rtrim(trim($item['sub']??''),'/'))\n            || !instantPayInstantOrderMatchesCsvRow($item, $row)){\n            return false;\n"
      ],
      [
        "     * Returns a public paid item only when the order match is unique and verified.\n     */\n    function instantPayRecoverConfirmedRenewStatus(array $item){\n        $status = trim((string)($item['status'] ?? ''));\n\n        if($status === 'paid' || $status === 'payment_received_provision_failed'\n            || trim((string)($item['type'] ?? '')) !== 'تمدید'\n            || !function_exists('xuiLoadPayments')){\n            return null;\n",
        "     * Returns a public paid item only when the order match is unique and verified.\n     */\n    function instantPayRecoverConfirmedRenewStatus(array $item, &$needsReview = null){\n        $needsReview = false;\n        $status = trim((string)($item['status'] ?? ''));\n\n        if($status === 'paid' || $status === 'payment_received_provision_failed'\n            || !in_array($item['type']??'', ['خرید','تمدید'],true)\n            || !function_exists('xuiLoadPayments')){\n            return null;\n"
      ],
      [
        "            }\n\n            if(instantPayRenewOrderBindsCsv($item, $row)){\n                $matches[] = $index;\n\n",
        "            }\n\n            if(instantPayOrderBindsCsv($item, $row)){\n                $matches[] = $index;\n\n"
      ],
      [
        "        }\n\n        $sync = instantPaySyncPaidFromConfirmedCsv($matches[0]);\n\n",
        "        }\n\n        $needsReview = true;\n        $sync = instantPaySyncPaidFromConfirmedCsv($matches[0]);\n\n"
      ],
      [
        "            && is_array($sync['item'] ?? null)\n            && ($sync['item']['id'] ?? '') === ($item['id'] ?? '')){\n            return $sync['item'];\n        }\n",
        "            && is_array($sync['item'] ?? null)\n            && ($sync['item']['id'] ?? '') === ($item['id'] ?? '')){\n            $needsReview = false;\n            return $sync['item'];\n        }\n"
      ],
      [
        "\n    function instantPayRenewProvisionEvidence(array $row, array $item){\n        if(trim((string)($row[9] ?? '')) !== 'تمدید'){\n            return [\n                'ok' => false,\n",
        "\n    function instantPayRenewProvisionEvidence(array $row, array $item){\n        if(!in_array($row[9]??'', ['خرید','تمدید'],true)){\n            return [\n                'ok' => false,\n"
      ],
      [
        "        $resultLink = trim((string)($result['link'] ?? ''));\n\n        if($resultLink !== '' && $resultLink !== $csvLink){\n            return [\n                'ok' => false,\n",
        "        $resultLink = trim((string)($result['link'] ?? ''));\n\n        if(($row[9]==='خرید' && ($resultLink==='' || $storedTxn==='')) || ($resultLink !== '' && $resultLink !== $csvLink)){\n            return [\n                'ok' => false,\n"
      ],
      [
        "\n        foreach($items as $i => $item){\n            if(is_array($item) && instantPayRenewOrderBindsCsv($item, $row)){\n                $matches[] = $i;\n            }\n",
        "\n        foreach($items as $i => $item){\n            if(is_array($item) && instantPayOrderBindsCsv($item, $row)){\n                $matches[] = $i;\n            }\n"
      ],
      [
        "        $saved = max(0, $baseRial - $amount);\n        $ready = (($item['status'] ?? '') === 'paid');\n\n        return [\n",
        "        $saved = max(0, $baseRial - $amount);\n        $ready = (($item['status'] ?? '') === 'paid');\n        // Older manual confirmations sometimes lost the reservation metadata.\n        if($ready && ($item['type']??'')==='تمدید' && empty($item['renew_outcome'])){\n            foreach(xuiLoadPayments() as $row){\n                if(!instantPayRenewOrderBindsCsv($item,$row)) continue;\n                $ev=instantPayRenewProvisionEvidence($row,$item);\n                if(!empty($ev['ok'])) instantPayApplyRenewProvisionMeta($item,$ev['result']);\n                break;\n            }\n        }\n\n        return [\n"
      ],
      [
        "\n    function instantPayGet($id){\n        $items = instantPayExpireDue();\n        $id = trim((string)$id);\n\n        foreach($items as $item){\n            if(($item['id'] ?? '') === $id){\n                return $item;\n            }\n",
        "\n    function instantPayGet($id){\n        // Poll an atomic snapshot without waiting for a slow provisioning request.\n        $id = trim((string)$id);\n        foreach(instantPayLoad() as $item){\n            if(($item['id'] ?? '') === $id){\n                if(($item['status']??'')==='waiting' && intval($item['expires_at']??0)<time()){\n                    $item['status']='expired';\n                }\n                return $item;\n            }\n"
      ],
      [
        "\n    function instantPayCreate($opts){\n        $username = trim((string)($opts['user'] ?? ''));\n        $type = trim((string)($opts['type'] ?? 'خرید'));\n",
        "\n    function instantPayCreate($opts){\n        return instantPayWithStoreLock(static function() use ($opts){\n            return instantPayCreateLocked($opts);\n        });\n    }\n\n    function instantPayCreateLocked($opts){\n        $username = trim((string)($opts['user'] ?? ''));\n        $type = trim((string)($opts['type'] ?? 'خرید'));\n"
      ],
      [
        "        $payments[] = $row;\n        $csvIndex = count($payments) - 1;\n        xuiSavePayments($payments);\n\n        $item = [\n",
        "        $payments[] = $row;\n        $csvIndex = count($payments) - 1;\n        if(!xuiSavePayments($payments)){\n            return ['ok'=>false,'error'=>'ثبت فاکتور ناموفق بود. مبلغی واریز نکنید.'];\n        }\n\n        $item = [\n"
      ],
      [
        "\n        $items[] = $item;\n        instantPaySave($items);\n\n        // اطلاع تلگرام فقط بعد از تأیید پرداخت ارسال می‌شود (نه در شروع مهلت)\n",
        "\n        $items[] = $item;\n        if(!instantPaySave($items)){\n            return ['ok'=>false,'error'=>'ثبت سفارش ناموفق بود. مبلغی واریز نکنید.'];\n        }\n\n        // اطلاع تلگرام فقط بعد از تأیید پرداخت ارسال می‌شود (نه در شروع مهلت)\n"
      ],
      [
        "        $items[$idx]['payment_received_at'] = time();\n        $items[$idx]['matched_amount'] = $matchedAmount;\n        $items[$idx]['matched_text'] = substr((string)($meta['text'] ?? ''), 0, 500);\n        $items[$idx]['message'] = 'واریز تأیید شد؛ در حال فعال‌سازی اشتراک…';\n\n",
        "        $items[$idx]['payment_received_at'] = time();\n        $items[$idx]['matched_amount'] = $matchedAmount;\n        $items[$idx]['matched_text'] = mb_strcut((string)($meta['text'] ?? ''), 0, 500, 'UTF-8');\n        $items[$idx]['message'] = 'واریز تأیید شد؛ در حال فعال‌سازی اشتراک…';\n\n"
      ],
      [
        "        instantPayApplyRenewProvisionMeta($items[$idx], is_array($result) ? $result : []);\n        $items[$idx]['matched_amount'] = intval($meta['amount'] ?? 0);\n        $items[$idx]['matched_text'] = substr((string)($meta['text'] ?? ''), 0, 500);\n\n        if(!instantPaySave($items)){\n",
        "        instantPayApplyRenewProvisionMeta($items[$idx], is_array($result) ? $result : []);\n        $items[$idx]['matched_amount'] = intval($meta['amount'] ?? 0);\n        $items[$idx]['matched_text'] = mb_strcut((string)($meta['text'] ?? ''), 0, 500, 'UTF-8');\n\n        if(!instantPaySave($items)){\n"
      ]
    ]
  ],
  "renew.php": [
    "1cea78d1e3ebfccc46a0a23f19e2bf1209690925b9b36e2465f2f841ff0909eb",
    [
      [
        "</div>\n\n<script src=\"assets/orbit/orbit.js?v=1\"></script>\n<script>\nconst plansData = <?php echo json_encode($plansUi, JSON_UNESCAPED_UNICODE); ?>;\n",
        "</div>\n\n<script src=\"assets/orbit/orbit.js?v=2\"></script>\n<script>\nconst plansData = <?php echo json_encode($plansUi, JSON_UNESCAPED_UNICODE); ?>;\n"
      ],
      [
        "        if(successDetail) successDetail.textContent = item.queued_behind\n            ? 'این اشتراک از قبل رزرو دارد. پلن جدید به انتهای صف اضافه شد. پلن‌ها به ترتیب خرید و پس از پایان حجم یا زمان پلن قبلی به‌صورت خودکار فعال می‌شوند.'\n            : 'چون اشتراک شما هنوز فعال است، پلن جدید برایتان رزرو شد. به محض اینکه حجم یا زمان اشتراک فعلی تمام شود، پلن جدید به‌صورت خودکار فعال می‌شود. نیازی به تمدید دوباره نیست.';\n        return;\n    }\n",
        "        if(successDetail) successDetail.textContent = item.queued_behind\n            ? 'این اشتراک از قبل رزرو دارد. پلن جدید به انتهای صف اضافه شد. پلن‌ها به ترتیب خرید و پس از پایان حجم یا زمان پلن قبلی به‌صورت خودکار فعال می‌شوند.'\n            : 'چون از اشتراک فعلی شما هنوز زمان و حجم باقی مانده، پلن جدید رزرو شد. به محض پایان حجم یا زمان اشتراک فعلی، پلن جدید به‌صورت خودکار فعال می‌شود. نیازی به پرداخت دوباره نیست.';\n        return;\n    }\n"
      ],
      [
        "}\n\nfunction renderPay(item){\n    currentPay = item;\n    if(payCreating) payCreating.classList.remove('is-visible');\n",
        "}\n\nlet processingSince = 0;\nfunction renderPay(item){\n    checkoutNotice(instantPay,'');\n    if(currentPay?.id!==item.id || !['processing','payment_received'].includes(item.status))processingSince=0;\n    currentPay = item;\n    if(payCreating) payCreating.classList.remove('is-visible');\n"
      ],
      [
        "    const restart = document.getElementById('restartPayBtn');\n    if(restart) restart.hidden = true;\n    if(item.status === 'processing' || item.status === 'payment_received') return;\n    if(item.status === 'payment_received_provision_failed'){\n        stopPayWatchers();\n        instantStatus.hidden = false;\n        instantStatus.textContent = item.provision_error || item.message || 'واریز ثبت شد اما درخواست تکمیل نشد. با پشتیبانی تماس بگیرید.';\n        return;\n    }\n",
        "    const restart = document.getElementById('restartPayBtn');\n    if(restart) restart.hidden = true;\n    if(item.status === 'processing' || item.status === 'payment_received'){\n        processingSince ||= Date.now();\n        if(item.needs_review){\n            checkoutNotice(instantPay,'فاکتور تایید شده اما وضعیت تحویل اشتراک هنوز مشخص نیست. دوباره پرداخت نکنید. کد پیگیری '+(item.code||''));\n        }else if(Date.now()-processingSince>45000 || (item.payment_received_at && Date.now()/1000-item.payment_received_at>45)){\n            checkoutNotice(instantPay,'واریز ثبت شد. تکمیل سفارش بیشتر از معمول طول کشیده. دوباره پرداخت نکنید. کد پیگیری '+(item.code||''));\n        }\n        return;\n    }\n    if(item.status === 'payment_received_provision_failed'){\n        stopPayWatchers();\n        instantStatus.hidden = false;\n        instantStatus.textContent = 'واریز ثبت شد اما تحویل اشتراک تایید نشد.';\n        checkoutNotice(instantPay,'دوباره پرداخت نکنید. کد پیگیری '+(item.code||''));\n        return;\n    }\n"
      ],
      [
        "        stopPayWatchers();\n        orbit.paid(function(confirmed){\n            fillResult(confirmed);\n            showStep(3);\n            window.scrollTo({ top: 0, behavior: 'smooth' });\n        });\n",
        "        stopPayWatchers();\n        orbit.paid(function(confirmed){\n            showStep(3);\n            fillResult(confirmed);\n            window.scrollTo({ top: 0, behavior: 'smooth' });\n        });\n"
      ],
      [
        "}\n\nfunction pollPayStatus(id){\n    const epoch = pollEpoch;\n    fetch('instant-pay-api.php?action=status&id=' + encodeURIComponent(id), {\n        credentials: 'same-origin', cache: 'no-store'\n    })\n    .then(r => r.json())\n    .then(function(data){\n        if(epoch !== pollEpoch || !currentPay || currentPay.id !== id ||\n            !data || !data.ok || !data.item || data.item.id !== id) return;\n        if(instantPay.hasAttribute('data-busy') && ['waiting','expired'].includes(data.item.status)) return;\n        renderPay(data.item);\n    })\n    .catch(function(){});\n}\n\n",
        "}\n\nlet activeCheck = null;\nasync function pollPayStatus(id){\n    const epoch = pollEpoch;\n    if(activeCheck===epoch || document.hidden)return;\n    activeCheck=epoch;\n    try{\n        const item=await checkoutStatus(id);\n        if(epoch!==pollEpoch || currentPay?.id!==id)return;\n        if(instantPay.hasAttribute('data-busy') && ['waiting','expired'].includes(item.status))return;\n        renderPay(item);\n    }catch(error){\n        if(epoch===pollEpoch && currentPay?.id===id){\n            checkoutNotice(instantPay,checkoutIssue(error),()=>pollPayStatus(id));\n        }\n    }finally{\n        if(activeCheck===epoch)activeCheck=null;\n    }\n}\n\n"
      ],
      [
        "            body.set('coupon_code', couponCodeInput.value.trim());\n        }\n        fetch('instant-pay-api.php', {\n            method: 'POST',\n            credentials: 'same-origin',\n",
        "            body.set('coupon_code', couponCodeInput.value.trim());\n        }\n        checkoutPost('instant-pay-api.php', {\n            method: 'POST',\n            credentials: 'same-origin',\n"
      ],
      [
        "        body.set('action', 'cancel');\n        body.set('id', prevId);\n        fetch('instant-pay-api.php', {\n            method: 'POST',\n            credentials: 'same-origin',\n            headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },\n            body: body.toString()\n        }).finally(startCreate);\n    } else {\n        startCreate();\n",
        "        body.set('action', 'cancel');\n        body.set('id', prevId);\n        checkoutPost('instant-pay-api.php', {\n            method: 'POST',\n            credentials: 'same-origin',\n            headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },\n            body: body.toString()\n         }).then(r=>r.json()).then(data=>{\n            if(!data.ok || !data.cancelled) throw new Error();\n            startCreate();\n        }).catch(()=>{\n            payCreateInFlight=false;\n            showPayCreateError('وضعیت سفارش قبلی مشخص نیست. صفحه را دوباره باز کنید و در صورت واریز مجدد پرداخت نکنید.');\n        });\n    } else {\n        startCreate();\n"
      ],
      [
        "</script>\n<?php if($resumeCheckout !== null){ ?>\n<script src=\"assets/js/checkout-pending.js?v=3\"></script>\n<?php } ?>\n</body>\n",
        "</script>\n<?php if($resumeCheckout !== null){ ?>\n<script src=\"assets/js/checkout-pending.js?v=4\"></script>\n<?php } ?>\n</body>\n"
      ]
    ]
  ],
  "renew_reserve_lib.php": [
    "cfccd3b2c9ca0ac838c2e9249f6e6536a0a5cd41ce91c00f9f0c23988e15c35d",
    [
      [
        "\n    function renewReserveUserMessageReserved(){\n        return 'پرداخت تایید شد و پلن جدید شما در صف رزرو قرار گرفت. با پایان حجم یا زمان اشتراک فعلی، پلن‌های رزروشده به ترتیب خرید فعال می‌شوند.';\n    }\n\n",
        "\n    function renewReserveUserMessageReserved(){\n        return 'پرداخت تایید شد. چون اشتراک فعلی شما هنوز فعال است، پلن جدید رزرو شد. به محض پایان حجم یا زمان اشتراک فعلی، پلن‌های رزروشده به ترتیب خرید و به‌صورت خودکار فعال می‌شوند. نیازی به پرداخت دوباره نیست.';\n    }\n\n"
      ]
    ]
  ],
  "subscriptions.php": [
    "85f95f094ce2d84a339cb6d8451e7954845e19e7ec4a19a2e58c7cdcea4c6b0f",
    [
      [
        "<?php if($countReserved){ ?>\n<span class=\"reserveTag\">این اشتراک رزرو دارد<?= $countReserved > 1 ? ' · ' . $countReserved . ' پلن' : '' ?></span>\n<span class=\"reserveNext\"><?= $review ? 'وضعیت رزرو در انتظار بررسی است' : 'پلن بعدی ' . $h($item['reserves'][0]['plan_text'] ?? '') ?></span>\n<?php } ?>\n<span class=\"subLifeTag\" data-life-tag<?php echo $lifeTagHidden; ?>><?php echo $h($lifeTagText); ?></span>\n",
        "<?php if($countReserved){ ?>\n<span class=\"reserveTag\">این اشتراک رزرو دارد<?= $countReserved > 1 ? ' · ' . $countReserved . ' پلن' : '' ?></span>\n<span class=\"reserveNext\"><?= $review ? 'وضعیت رزرو در انتظار بررسی است' : 'پلن بعدی ' . $h($item['reserves'][0]['plan_text'] ?? '') . ' • به محض پایان حجم یا زمان اشتراک فعلی، رزروها به ترتیب خرید خودکار فعال می‌شوند.' ?></span>\n<?php } ?>\n<span class=\"subLifeTag\" data-life-tag<?php echo $lifeTagHidden; ?>><?php echo $h($lifeTagText); ?></span>\n"
      ]
    ]
  ],
  "xui_lib.php": [
    "644299d99b513e8dbd0d91c8c0b864088e5185d8637a9bc380362fb0279691bb",
    [
      [
        "\n        if(is_array($stored) && ($stored['state'] ?? '') === 'done' && is_array($stored['result'] ?? null)){\n            return array_merge($stored['result'], [\n                'ok' => true,\n",
        "\n        if(is_array($stored) && ($stored['state'] ?? '') === 'done' && is_array($stored['result'] ?? null)){\n            if(empty($stored['result']['ok'])) return ['ok'=>false,'code'=>'provision_not_verified','error'=>'نتیجه تمدید تایید نشد'];\n            return array_merge($stored['result'], [\n                'ok' => true,\n"
      ],
      [
        "        }\n\n        return [\n            'ok' => true,\n            'already' => true,\n            'link' => $row[7] ?? '',\n        ];\n    }\n\n",
        "        }\n\n        return ['ok'=>false,'code'=>'provision_not_verified','error'=>'نتیجه تمدید نامشخص است؛ بررسی دستی لازم است'];\n    }\n\n"
      ],
      [
        "        }\n\n        $existingStore = xuiRenewProvisionStoreRead($provisionKey);\n\n",
        "        }\n\n        if(empty($result['ok']) || xuiPaymentRowProvisionKey($payments[$index]) !== $provisionKey){\n            return ['ok'=>false,'code'=>'provision_not_verified','error'=>'نتیجه یا شناسه سفارش تایید نشد؛ بررسی دستی لازم است'];\n        }\n        $existingStore = xuiRenewProvisionStoreRead($provisionKey);\n\n"
      ],
      [
        "        }\n\n        $handle = fopen(xuiPaymentsPath(), 'w');\n\n        if($handle === false){\n            return false;\n        }\n\n        foreach($rows as $row){\n            fputcsv($handle, $row);\n        }\n\n        return fclose($handle);\n    }\n\n    function xuiApprovePaymentIndex($index, $typeHint = ''){\n        $index = intval($index);\n        $payments = xuiLoadPayments();\n",
        "        }\n\n        $path=xuiPaymentsPath();\n        $tmp=$path.'.'.bin2hex(random_bytes(8)).'.tmp';\n        $handle=fopen($tmp,'xb');\n        if(!$handle) return false;\n        try{\n            if(!chmod($tmp,0600)) return false;\n            foreach($rows as $row){\n                if(fputcsv($handle,$row)===false) return false;\n            }\n            if(!fflush($handle) || !fclose($handle)) return false;\n            return rename($tmp,$path);\n        }finally{\n            if(is_resource($handle)) fclose($handle);\n            if(is_file($tmp)) @unlink($tmp);\n        }\n    }\n\n    function xuiApprovePaymentIndex($index, $typeHint = ''){\n        if(function_exists('instantPayWithStoreLock')){\n            return instantPayWithStoreLock(static fn()=>xuiApprovePaymentIndexGuarded($index,$typeHint));\n        }\n        return xuiApprovePaymentIndexGuarded($index,$typeHint);\n    }\n\n    function xuiApprovePaymentIndexGuarded($index, $typeHint){\n        $index = intval($index);\n        $payments = xuiLoadPayments();\n"
      ]
    ]
  ]
}
ROOT = Path('/var/www/html')
STORE = Path('/root')
MARKER = STORE/'pnv-delivery-last'
def require(ok, message):
    if not ok:
        raise SystemExit('STOP '+str(message))

def digest(data):
    return hashlib.sha256(data).hexdigest() if data is not None else None

def read(path):
    require(not path.is_symlink() and path.resolve()==path and (not path.exists() or path.is_file()), path)
    return path.read_bytes() if path.exists() else None

def save(path, data, attrs):
    if data is None:
        path.unlink()
        return
    if not path.parent.exists():
        path.parent.mkdir()
        path.parent.chmod(0o755)
    fd,tmp = tempfile.mkstemp(dir=path.parent,prefix='.pnv-delivery-')
    try:
        with os.fdopen(fd,'wb') as stream:
            stream.write(data)
            os.fchown(fd,*attrs[:2])
            os.fchmod(fd,attrs[2])
            os.fsync(fd)
        os.replace(tmp,path)
    finally:
        if os.path.exists(tmp):
            os.unlink(tmp)


def targets():
    yield from PATCHES
    for name in ('instant_pay_lib.php','renew_reserve_lib.php','xui_lib.php'):
        rel='bigjay_controller/'+name
        if (ROOT/rel).is_file() and (ROOT/rel).stat().st_size>5000:
            yield rel

import re, time, collections, csv

def adapt_payment(text):
    # Only a single standalone assignment, followed by a guarded failure
    # redirect, then the success flash. Preserve both server-specific URLs.
    anchor = re.compile(r"""(?mx)
        ^[ \t]*\$result\s*=\s*xuiApprovePaymentIndex\s*\(
        \s*\$index\s*,\s*['"]خرید['"]\s*\)\s*;
        \s*if\s*\(\s*empty\s*\(\s*\$result\[['"]ok['"]\]\s*\)\s*\)\s*\{
        \s*\$_SESSION\[['"]payment_error['"]\]\s*=[^;{}]+;
        \s*(?P<redirect>header\s*\([^;{}]+\)\s*;)
        \s*exit\s*(?:\(\s*\))?\s*;\s*\}
        (?=\s*\$_SESSION\[['"]payment_message['"]\]\s*=)
    """)
    before,after=PATCHES['admin/payments.php'][1][0]
    if before in text or after in text:
        require(text.count('instantPaySyncPaidFromConfirmedCsv($index)')==int(after in text),'admin/payments.php unexpected existing sync')
        return
    matches=list(anchor.finditer(text))
    require(len(matches)==1 and len(re.findall(r'\bxuiApprovePaymentIndex\s*\(',text))==1
            and 'instantPaySyncPaidFromConfirmedCsv' not in text,'admin/payments.php unknown approval block')
    found=matches[0]
    redirect=found['redirect']
    require('Location:' in redirect and 'payments' in redirect,'admin/payments.php unexpected redirect')
    addition=after[after.index("\n\n        if(function_exists"):after.index("\n        $_SESSION['payment_message']")]
    addition=re.sub(r"header\('Location: '[^;]+;",lambda _:redirect,addition)
    require(redirect in addition,'admin/payments.php missing redirect')
    return text[:found.end()]+addition+text[found.end():]

def report(sms_path=Path('/var/lib/pnv-direct-sms/state.json')):
    now=int(time.time())
    def age(value):
        return now-int(value) if value else None
    def load(path,kind):
        data=json.loads(path.read_bytes())
        if not isinstance(data,kind): raise ValueError()
        return data
    def counts(values):
        return dict(collections.Counter(v if isinstance(v,str) and re.fullmatch('[a-z_]{1,50}',v) else 'unknown' for v in values))
    def section(name,fn):
        try: print(name,json.dumps(fn(),ensure_ascii=False))
        except Exception as e: print(name,'UNAVAILABLE',type(e).__name__)
    def phone():
        s=load(sms_path,dict)
        h=s.get('health') or {}
        v=str(h.get('version',''))
        profiles=[s.get('payment_policy') or {}]+list((s.get('bank_profiles') or {}).values()) if isinstance(s.get('bank_profiles',{}),dict) else [s.get('payment_policy') or {}]
        sms=[m for m in s['messages'] if m.get('source')=='sms' and int(m.get('saved_at',0))>=now-86400]
        return dict(paired=bool(s.get('device')),contact_age_s=age(s.get('last_contact')),sms_age_s=age(s.get('last_sms')),
                    heartbeat_age_s=age(h.get('at')),scan_age_s=age(h.get('last_scan')),oldest_pending_s=age(h.get('oldest')),
                    app=v if re.fullmatch(r'[0-9.]+-direct',v) else 'unknown',
                    pending=h.get('pending'),rejected=h.get('rejected'),auto=h.get('auto'),recovery=h.get('recovery'),
                    auto_profiles=sum(bool(p.get('auto')) for p in profiles),
                    unmatched_age_minutes=[age(m.get('saved_at'))//60 for m in sms if (m.get('execution') or {}).get('result')=='unmatched_payment'][-10:],
                    retained_sms_24h=counts((m.get('execution') or {}).get('result','no_result') for m in sms))
    def cron():
        h=load(ROOT/'db/locks/renew_health.json',dict)
        return dict(ok=h.get('ok'),age_s=age(h.get('checked_at')),last_success_age_s=age(h.get('last_success')),
                    **{k:h['summary'].get(k) for k in ('waiting','failed','manual_review','api_errors','unchecked','oldest_check_age')})
    def orders():
        data=load(ROOT/'db/instant_payments.json',list)
        recent=[o for o in data if int(o.get('created_at') or 0)>=now-86400]
        q=load(ROOT/'db/renew_reservations.json',list)
        qids={r.get('id') for r in q if r.get('id')}
        issues=collections.Counter()
        for o in recent:
            st=o.get('status')
            if st in ('payment_received','processing') and now-int(o.get('payment_received_at') or o['created_at'])>300:
                issues['processing_age_estimate_gt_5m']+=1
            if st=='paid' and o.get('renew_outcome')=='reserved' and o.get('renew_reserve_id') not in qids:
                issues['missing_reservation_id']+=1
        with (ROOT/'invoices/payments.csv').open(encoding='utf-8-sig',newline='') as f:
            for r in csv.reader(f):
                if len(r)<14 or not r[8].isdigit() or int(r[8])<now-86400 or r[6].strip()!='تایید شد' or not r[3].startswith('AUTO-'):continue
                key=hashlib.sha256('|'.join([r[0].strip().lower(),r[3].strip(),str(int(r[8])),str(int(r[12])),r[9].strip()]).encode()).hexdigest()
                path=ROOT/'db/locks'/('renew_provision_'+key+'.json')
                proof=load(path,dict) if path.is_file() else {}
                result=proof.get('result') or {}
                if proof.get('state')!='done' or proof.get('transaction_id')!=key or not result.get('ok') or not r[7] or result.get('link')!=r[7]:
                    issues['confirmed_proof_needs_review']+=1
                match=[o for o in recent if o.get('user')==r[0] and int(o['created_at'])==int(r[8]) and o.get('type')==r[9] and int(o.get('code') or 0)==int(r[13] or 0) and int(o.get('amount') or 0)==int(r[12])]
                if len(match)!=1 or match[0].get('status')!='paid':
                    issues['confirmed_status_needs_review']+=1
        return dict(created_24h=counts(o.get('status') for o in recent),review_24h=dict(issues),reservations_all=counts(r.get('status') for r in q))
    section('PHONE',phone)
    section('CRON',cron)
    section('ORDERS',orders)

def scan():
    errors=0
    changed=0
    for rel in targets():
        try:
            data=read(ROOT/rel)
            new=update(rel,data)
            require(update(rel,new)==new,rel+' not idempotent')
            if rel in ['buy.php','renew.php']:
                for token in [b'async function pollPayStatus(',b'let activeCheck =',b'checkoutPost(',b'if(item.needs_review)',b'let pollEpoch',b'pollEpoch++']:
                    require(token in new,rel+' missing '+token.decode())
                if shutil.which('node'):
                    for script in re.findall(rb'<script>(.*?)</script>',new,re.S):
                        if b'function renderPay(' in script:
                            js=re.sub(rb'<\?.*?\?>',b'null',script,flags=re.S)
                            subprocess.run(['node','--check'],input=js,check=True,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
            if rel.endswith('.php'):
                subprocess.run(['php','-l'],input=new,check=True,stdout=subprocess.DEVNULL)
            changed+=int(new!=data)
            print('READY' if new!=data else 'CURRENT',rel)
        except (SystemExit,Exception) as e:
            errors+=1
            print('CONFLICT',rel,str(e)[:140])
            raw=(read(ROOT/rel) or b'').decode(errors='replace').replace('\r\n','\n')
            key=rel.split('/',1)[1] if rel.startswith('bigjay_controller/') else rel
            for i,(before,after) in enumerate(PATCHES[key][1],1):
                if before not in raw and after not in raw: print('  unmatched section',i)
            if rel=='renew.php':
                for i,line in enumerate(raw.splitlines(),1):
                    if 1181<=i<=1198: print(i,re.sub(r"['\"][^'\"]*['\"]","'...'",line.strip())[:125])
            if rel in ('buy.php','renew.php') or rel.endswith('instant_pay_lib.php'):
                for line_no,line in enumerate(raw.splitlines(),1):
                    if any(token in line for token in ('startCreate','prevId','function pollPayStatus','function ensureInstantPay','status === \'processing\'','function instantPayRenew','function instantPayInstantOrderMatchesCsvRow','function instantPaySyncPaid','function instantPayRecover','function instantPayCsvRowAmountRial','function instantPayOrderBindsCsv')):
                        prefix=line.strip().split('{')[0][:115]
                        print(line_no,re.sub(r"['\"][^'\"]*['\"]","'...'",prefix))
            if rel.startswith('admin/'):
                for i,line in enumerate(raw.splitlines(),1):
                    if any(k in line for k in ('xuiApprovePaymentIndex(', 'payment_message','payment_error','instantPaySyncPaidFromConfirmedCsv','approve_index','empty($result','header(')):
                        print(i,re.sub(r"""(['"])(.*?)\1""","'...'",line.strip())[:125])
    print('CONFLICTS',errors,'CHANGES',changed)
    require(not errors,'incompatible files; no changes made')
    print('PRECHECK OK' if changed else 'Already up to date.')


HELPERS={'instantPayRenewOrderBindsCsv': "    function instantPayRenewOrderBindsCsv(array $item, array $row){\n        return ($item['type']??'')==='تمدید' && instantPayOrderBindsCsv($item,$row);\n    }", 'instantPayOrderBindsCsv': "    function instantPayOrderBindsCsv(array $item, array $row){\n        if(!in_array($item['type']??'', ['خرید','تمدید'], true)\n            || ($row[9]??'') !== $item['type']\n            || ($item['type']==='خرید' && trim($row[1]??'')!==trim($item['subname']??''))\n            || ($item['type']==='تمدید' && rtrim(trim($row[1]??''),'/')!==rtrim(trim($item['sub']??''),'/'))\n            || !instantPayInstantOrderMatchesCsvRow($item, $row)){\n            return false;\n        }\n\n        $created = intval($item['created_at'] ?? 0);\n        $csvCreated = intval($row[8] ?? 0);\n        $code = intval($item['code'] ?? 0);\n        $csvCode = intval($row[13] ?? 0);\n        $amount = intval($item['amount'] ?? 0);\n        $csvAmount = instantPayCsvRowAmountRial($row);\n\n        if($created <= 0 || $csvCreated !== $created\n            || $code <= 0 || $csvCode !== $code\n            || $amount <= 0 || $csvAmount !== $amount){\n            return false;\n        }\n\n        $plan = trim((string)($item['plan'] ?? ''));\n        $csvPlan = trim((string)($row[2] ?? ''));\n\n        if($plan !== '' && $csvPlan !== '' && $plan !== $csvPlan){\n            return false;\n        }\n\n        return true;\n    }", 'instantPayRecoverConfirmedRenewStatus': "    function instantPayRecoverConfirmedRenewStatus(array $item, &$needsReview = null){\n        $needsReview = false;\n        $status = trim((string)($item['status'] ?? ''));\n\n        if($status === 'paid' || $status === 'payment_received_provision_failed'\n            || !in_array($item['type']??'', ['خرید','تمدید'],true)\n            || !function_exists('xuiLoadPayments')){\n            return null;\n        }\n\n        $payments = xuiLoadPayments();\n        $matches = [];\n\n        foreach($payments as $index => $row){\n            if(!is_array($row) || trim((string)($row[6] ?? '')) !== 'تایید شد'){\n                continue;\n            }\n\n            if(instantPayOrderBindsCsv($item, $row)){\n                $matches[] = $index;\n\n                if(count($matches) > 1){\n                    return null;\n                }\n            }\n        }\n\n        if(count($matches) !== 1){\n            return null;\n        }\n\n        $needsReview = true;\n        $sync = instantPaySyncPaidFromConfirmedCsv($matches[0]);\n\n        if(!empty($sync['ok'])\n            && is_array($sync['item'] ?? null)\n            && ($sync['item']['id'] ?? '') === ($item['id'] ?? '')){\n            $needsReview = false;\n            return $sync['item'];\n        }\n\n        return null;\n    }", 'instantPayRenewProvisionEvidence': "    function instantPayRenewProvisionEvidence(array $row, array $item){\n        if(!in_array($row[9]??'', ['خرید','تمدید'],true)){\n            return [\n                'ok' => false,\n                'code' => 'provision_not_verified',\n                'error' => 'این مسیر فقط برای سفارش تمدید است',\n            ];\n        }\n\n        if(!instantPayInstantOrderMatchesCsvRow($item, $row)){\n            return [\n                'ok' => false,\n                'code' => 'order_binding_mismatch',\n                'error' => 'شناسه سفارش Instant Pay با ردیف CSV تطابق ندارد',\n            ];\n        }\n\n        if(trim((string)($row[6] ?? '')) !== 'تایید شد'){\n            return [\n                'ok' => false,\n                'code' => 'provision_not_verified',\n                'error' => 'رد CSV هنوز تأیید نهایی نشده است',\n            ];\n        }\n\n        $csvLink = trim((string)($row[7] ?? ''));\n\n        if(!instantPayLooksLikeSubscriptionLink($csvLink)){\n            return [\n                'ok' => false,\n                'code' => 'provision_not_verified',\n                'error' => 'لینک معتبر پس از تمدید در CSV موجود نیست',\n            ];\n        }\n\n        if(!function_exists('xuiPaymentRowProvisionKey') || !function_exists('xuiRenewProvisionStoreRead')){\n            return [\n                'ok' => false,\n                'code' => 'provision_not_verified',\n                'error' => 'شواهد فعال\u200cسازی تمدید قابل بررسی نیست',\n            ];\n        }\n\n        $provisionKey = xuiPaymentRowProvisionKey($row);\n        $stored = xuiRenewProvisionStoreRead($provisionKey);\n\n        if(!is_array($stored)){\n            return [\n                'ok' => false,\n                'code' => 'provision_not_verified',\n                'error' => 'شواهد موفقیت تمدید برای این سفارش یافت نشد',\n            ];\n        }\n\n        $storedTxn = trim((string)($stored['transaction_id'] ?? ''));\n\n        if($storedTxn !== '' && function_exists('xuiPaymentRowTransactionId')){\n            $rowTxn = xuiPaymentRowTransactionId($row);\n\n            if($storedTxn !== $rowTxn){\n                return [\n                    'ok' => false,\n                    'code' => 'order_binding_mismatch',\n                    'error' => 'شناسه تراکنش provision با سفارش CSV یکی نیست',\n                ];\n            }\n        }\n\n        $state = trim((string)($stored['state'] ?? ''));\n        $result = is_array($stored['result'] ?? null) ? $stored['result'] : null;\n\n        if($state === 'ambiguous_provision' || ($result !== null && empty($result['ok']))){\n            return [\n                'ok' => false,\n                'code' => 'provision_failed',\n                'error' => trim((string)($stored['error'] ?? ($result['error'] ?? 'تمدید اشتراک ناموفق بود'))),\n            ];\n        }\n\n        if($state === 'processing'){\n            return [\n                'ok' => false,\n                'code' => 'provision_in_progress',\n                'error' => 'تمدید این سفارش هنوز در حال انجام است',\n            ];\n        }\n\n        $verified = $state === 'done' && is_array($result) && !empty($result['ok']);\n\n        if(!$verified){\n            return [\n                'ok' => false,\n                'code' => 'provision_not_verified',\n                'error' => 'موفقیت نهایی تمدید برای این سفارش تأیید نشده است',\n            ];\n        }\n\n        $resultLink = trim((string)($result['link'] ?? ''));\n\n        if(($row[9]==='خرید' && ($resultLink==='' || $storedTxn==='')) || ($resultLink !== '' && $resultLink !== $csvLink)){\n            return [\n                'ok' => false,\n                'code' => 'order_binding_mismatch',\n                'error' => 'لینک نتیجه تمدید با ردیف CSV سازگار نیست',\n            ];\n        }\n\n        return [\n            'ok' => true,\n            'link' => $resultLink !== '' ? $resultLink : $csvLink,\n            'result' => $result,\n            'provision_key' => $provisionKey,\n        ];\n    }"}
SELECTOR="\n        $items = instantPayLoad();\n        $matches = [];\n\n        foreach($items as $i => $item){\n            if(is_array($item) && instantPayOrderBindsCsv($item, $row)){\n                $matches[] = $i;\n            }\n        }\n\n        // Legacy/manual CSV rows may have no Instant Pay order. Never invent one.\n        if(count($matches) === 0){\n            return ['ok' => true, 'skipped' => true];\n        }\n\n        if(count($matches) !== 1){\n            return [\n                'ok' => false,\n                'code' => 'order_binding_mismatch',\n                'error' => 'بیش از یک سفارش مطابق با این پرداخت پیدا شد',\n            ];\n        }\n\n        $idx = $matches[0];\n        $orderId = trim((string)($items[$idx]['id'] ?? ''));\n\n        if($orderId === ''){\n            return ['ok' => false, 'code' => 'order_binding_mismatch', 'error' => 'شناسه سفارش معتبر نیست'];\n        }\n\n"
def once(pattern, text, label):
    found=list(re.finditer(pattern,text,re.M|re.S))
    require(len(found)==1,label+' count='+str(len(found)))
    return found[0]

def adapt_renew_admin(text):
    before,after=PATCHES['admin/renews.php'][1][0]
    if before in text or after in text: return text
    redirect="header('Location: ' . renewsListUrl(1, $redirectStatus));"
    original="header('Location: ' . pnvAdminUrl('index.php?page=renews'));"
    before,after=[x.replace(original,redirect) for x in (before,after)]
    if after in text: return text
    require('xuiApprovePaymentIndex(' in text and 'instantPaySyncPaidFromConfirmedCsv(' in text,'missing renewal approval')
    # Ignore spacing between tokens only, never loosen the assignment or CSV write.
    pattern=r'\s*'.join(re.escape(t) for t in before.split())
    m=once(pattern,text,'manual renew fallback')
    return text[:m.start()]+after.rstrip()+text[m.end():]

def adapt_library(text,rel):
    # Upgrade named matching/recovery helpers only. Preserve local storage, gateway,
    # approval code, and all other functions, including controller-specific paths.
    names=['instantPayRenewOrderBindsCsv','instantPayOrderBindsCsv','instantPayRecoverConfirmedRenewStatus','instantPayRenewProvisionEvidence']
    for dep in ['instantPayInstantOrderMatchesCsvRow','instantPayCsvRowAmountRial','instantPaySyncPaidFromConfirmedCsv','instantPaySyncPaidFromConfirmedCsvLocked']:
        require(text.count('function '+dep+'(')==1,rel+' missing '+dep)
    for name in names:
        if 'function '+name+'(' not in text: continue
        m=once(r'^    function '+name+r'\([^\n]*?\)\s*\{.*?^    \}',text,name)
        old=m[0]
        require('function ' not in old[14:] and old.count('{')==old.count('}') and '<?' not in old,rel+' boundary '+name)
        if name=='instantPayRenewProvisionEvidence':
            require('xuiRenewProvisionStoreRead' in old and 'provision_not_verified' in old and 'resultLink' in old,rel+' unexpected evidence helper')
        if name=='instantPayOrderBindsCsv':
            require(old==HELPERS[name],rel+' existing custom generic binding')
        text=text[:m.start()]+HELPERS[name]+text[m.end():]
    missing=[HELPERS[n] for n in names[:-1] if 'function '+n+'(' not in text]
    anchor='    function instantPayRenewProvisionEvidence('
    require(text.count(anchor)==1,'missing evidence helper')
    if missing:text=text.replace(anchor,'\n\n'.join(missing)+'\n\n'+anchor)
    locked=once(r'^    function instantPaySyncPaidFromConfirmedCsvLocked\([^\n]*\).*?^    \}',text,rel+' sync')
    block=locked[0]
    a="        $row = $payments[$csvIndex];"
    b="        $currentStatus ="
    require(block.count(a)==block.count(b)==1,rel+' selection boundary')
    i=block.index(a)+len(a)
    j=block.index(b,i)
    selector=block[i:j]
    require('instantPayLoad()' in selector and ('$user =' in selector or '$matches =' in selector) and not re.search(r'(?:instantPaySave|xuiApprove|file_put_contents|fwrite|function )',selector),rel+' unknown order selector')
    return text[:locked.start()+i]+SELECTOR+text[locked.start()+j:]

def adapt_checkout(text,key):
    parts=PATCHES[key][1]
    poll=5 if key=='buy.php' else 6
    old,new=parts[poll-1]
    if new not in text and old not in text:
        m=once(r'^function pollPayStatus\(id\)\s*\{.*?^\}',text,key+' poll')
        require(all(t in m[0] for t in ['pollEpoch','action=status','renderPay(data.item)','currentPay']) and 'POST' not in m[0],key+' unexpected poll')
        text=text[:m.start()]+new[new.index('let activeCheck'):].rstrip()+text[m.end():]
    if key=='renew.php':
        old,new=parts[3]
        if new not in text and old not in text:
            # Some PR84 deployments keep the poller alive on a failed delivery.
            # Only replace the short processing return; preserve local recovery logic.
            start="    if(item.status === 'processing'"
            failed="    if(item.status === 'payment_received_provision_failed'){"
            waiting=new[new.index(start):new.index(failed)]
            note=next(line for line in new.splitlines(True) if line.startswith("        checkoutNotice(instantPay,'دوباره"))
            fn=once(r"^function renderPay\(item\)\s*\{.*?^\}",text,key+' renderer')
            block=fn[0]
            paid="    if(item.status === 'paid'){"
            require(block.count(paid)==1,key+' paid branch')
            if waiting not in block:
                line=once(r"^    if\(item.status === 'processing' \|\| item.status === 'payment_received'\) return;[ \t]*\n",block,key+' processing return')
                require(line.start()<block.index(paid) and 'processingSince' not in block,key+' unexpected processing order')
                block=block[:line.start()]+waiting+block[line.end():]
            require(block.count(waiting)==1 and block.index(waiting)<block.index(paid),key+' processing order')
            if failed in block:
                require(block.count(failed)==1 and block.index(failed)>block.index(waiting),key+' failure branch')
                if note not in block:
                    block=block.replace(failed,failed+'\n'+note.rstrip(),1)
            elif "payment_received_provision_failed" not in block:
                block=block.replace(waiting,waiting+new[new.index(failed):],1)
            else:
                # The local renderer groups failed states. Add feedback without changing its branch.
                extra="    if(item.status === 'payment_received_provision_failed') {\n"+note+"    }\n"
                if extra not in block:
                    block=block.replace(waiting,waiting+extra,1)
            text=text[:fn.start()]+block+text[fn.end():]
    old,new=parts[poll+1]
    if old not in text and new not in text:
        m=once(r'^function ensureInstantPay\([^\n]*\).*?^\}',text,key+' create')
        block=m[0]
        if '.finally(startCreate)' in block:
            req=once(r"fetch\('instant-pay-api.php',\s*\{[^{}]*headers:\s*\{[^{}]*\}[^{}]*\}\)\.finally\(startCreate\);",block,key+' cancel')
            require('prevId' in block[:req.start()] and "'cancel'" in block[:req.start()],key+' cancel order')
            repl=new[new.index('checkoutPost('):new.index('\n    } else {')]
            repl=req[0].replace('fetch(','checkoutPost(',1).split('.finally(')[0]+repl[repl.index('.then(r=>r.json())'):]
            text=text[:m.start()+req.start()]+repl+text[m.start()+req.end():]
        elif 'checkoutPost(' in block and 'data.cancelled' in block:
            pass
        else:
            require("'cancel'" not in block and '"cancel"' not in block and 'startCreate();' in block and '.finally(' not in block,key+' unknown cancel path')
    return text


def update(rel,data):
    require(data,rel)
    key=rel.split('/',1)[1] if rel.startswith('bigjay_controller/') else rel
    expected,parts=PATCHES[key]
    if digest(data)==expected:
        return data
    text=data.decode()
    crlf='\r\n' in text and '\n' not in text.replace('\r\n','')
    if crlf: text=text.replace('\r\n','\n')
    def encode(t): return (t.replace('\n','\r\n') if crlf else t).encode()
    if rel=='admin/payments.php':
        if text.count('instantPaySyncPaidFromConfirmedCsv($index)')==1:
            start=text.find("\n\n        if(function_exists('instantPaySyncPaidFromConfirmedCsv')){")
            end=text.find("\n            }\n        }",start)
            require(start>=0 and end>start,rel+' unrecognized existing sync')
            original=text[:start]+text[end+len("\n            }\n        }"):]
            require(adapt_payment(original)==text or PATCHES[rel][1][0][1] in text,rel+' unexpected sync context')
            return data
        variant=adapt_payment(text)
        if variant is not None: return encode(variant)
    if key=='admin/renews.php' and PATCHES[key][1][0][0] not in text and PATCHES[key][1][0][1] not in text:
        return encode(adapt_renew_admin(text))
    if key=='instant_pay_lib.php' and any(a not in text and b not in text for a,b in parts[5:13]):
        text=adapt_library(text,rel)
        parts=parts[:5]+parts[13:]
    if key in ['buy.php','renew.php']:
        text=adapt_checkout(text,key)
        skip={5,7} if key=='buy.php' else {4,6,8}
        parts=[(a,b) for i,(a,b) in enumerate(parts,1) if i not in skip or a in text or b in text]
    for i,(before,after) in enumerate(parts,1):
        if after in text and (before not in text or before in after):
            require(text.count(after)==1 and text.count(before)==after.count(before),rel+' ambiguous '+str(i))
            continue
        require(text.count(before)==1 and text.count(after)==before.count(after),rel+' conflict '+str(i))
        text=text.replace(before,after,1)
    return encode(text)

def run(mode):
    os.umask(0o077)
    lock=open(STORE/'.pnv-admin-ui.lock','a')
    fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    require((ROOT/'admin/index.php').is_file() and (ROOT/'assets').is_dir(),ROOT)
    allowed=set(targets())
    if mode=='rollback':
        require(MARKER.is_file(),'no delivery backup')
        folder=Path(MARKER.read_text().strip())
        require(folder.parent==STORE and folder.name.startswith('pnv-delivery-') and folder.resolve()==folder,folder)
        saved=json.loads((folder/'manifest.json').read_text())
        require(set(saved)<=allowed,'unknown paths in backup')
        names=reversed(saved)
    else:
        names=targets()
        require(b'</head>' in read(ROOT/'admin/index.php'),'admin/index.php')
    before, after, attrs = {}, {}, {}
    for rel in names:
        path=ROOT/rel
        data=read(path)
        stat=path.stat() if data is not None else None
        attrs[rel]=[stat.st_uid,stat.st_gid,stat.st_mode&0o777] if stat else [os.getuid(),os.getgid(),0o644]
        if mode=='rollback':
            old,new,attrs[rel]=saved[rel]
            result=read(folder/rel)
            require(digest(result)==old,'backup damaged '+rel)
            require(digest(data) in (old,new),'changed since install '+rel)
        else:
            result=update(rel,data)
        if result==data:
            continue
        if mode!='rollback' and rel.endswith('.php'):
            subprocess.run(['php','-l'],input=result,check=True,stdout=subprocess.DEVNULL)
        before[rel],after[rel]=data,result
        print('READY',rel)
    if not after:
        print('Already up to date.')
        return
    if mode=='check':
        print('PRECHECK OK')
        return
    if mode=='apply':
        folder=Path(tempfile.mkdtemp(prefix='pnv-delivery-',dir=STORE))
        for rel,data in before.items():
            if data is not None:
                p=folder/rel
                p.parent.mkdir(parents=True,exist_ok=True)
                p.write_bytes(data)
                require(p.read_bytes()==data,rel)
        manifest={k:[digest(v),digest(after[k]),attrs[k]] for k,v in before.items()}
        (folder/'manifest.json').write_text(json.dumps(manifest))
        save(MARKER,str(folder).encode(),[os.getuid(),os.getgid(),0o600])
        print('CODE BACKUP',folder)
    done=[]
    try:
        for rel,data in after.items():
            path=ROOT/rel
            require(read(path)==before[rel],'concurrent update '+rel)
            save(path,data,attrs[rel])
            done.append(rel)
            require(read(path)==data,rel)
            if mode=='apply' and os.getuid()==0:
                subprocess.run(['runuser','-u','www-data','--','test','-r',str(path)],check=True)
    except BaseException:
        if mode=='apply':
            for rel in reversed(done):
                save(ROOT/rel,before[rel],attrs[rel])
        raise
    print(mode.upper()+' OK')

if __name__=='__main__':
    parser=argparse.ArgumentParser()
    parser.add_argument('mode',choices=['check','apply','rollback'],nargs='?',default='check')
    mode=parser.parse_args().mode
    if mode=='check':
        report()
        scan()
    elif mode=='apply':
        scan()
        run(mode)
    else:
        run(mode)
