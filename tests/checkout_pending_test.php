<?php

require_once __DIR__ . '/../checkout_pending_lib.php';

$paymentsPath = tempnam(sys_get_temp_dir(), 'pnv-checkout-csv-');
$ordersPath = tempnam(sys_get_temp_dir(), 'pnv-checkout-json-');
putenv('PNV_PAYMENTS_CSV_PATH=' . $paymentsPath);
putenv('PNV_INSTANT_PAYMENTS_PATH=' . $ordersPath);

try{
    $items = [];
    $csv = fopen($paymentsPath, 'w');
    $scenarios = [
        ['received-buy', 'alice', 'خرید', 'payment_received', 'درحال بررسی'],
        ['processing-renew', 'alice', 'تمدید', 'processing', 'در حال بررسی'],
        ['waiting-renew', 'alice', 'تمدید', 'waiting', 'درحال بررسی'],
        ['expired-renew', 'alice', 'تمدید', 'waiting', 'درحال بررسی'],
        ['amount-only', 'alice', 'خرید', 'waiting', 'درحال بررسی'],
        ['already-approved', 'alice', 'تمدید', 'processing', 'تایید شد'],
        ['rejected', 'alice', 'خرید', 'processing', 'رد شد'],
        ['other-user', 'bob', 'تمدید', 'processing', 'درحال بررسی'],
        ['provision-failed', 'alice', 'تمدید', 'payment_received_provision_failed', 'درحال بررسی'],
    ];
    foreach($scenarios as $index => [$id, $user, $type, $status, $csvStatus]){
        $code = 1100 + $index;
        $created = 1750000000 + $index;
        $amount = 1000000 + $code;
        $items[] = [
            'id' => $id,
            'user' => $user,
            'type' => $type,
            'code' => $code,
            'created_at' => $created,
            'amount' => $amount,
            'status' => $status,
            'expires_at' => time() + ($id === 'expired-renew' ? -60 : 600),
        ];
        fputcsv($csv, [$user, 'target', 'plan', 'AUTO-' . $code, '', '', $csvStatus, '', $created, $type, '', 0, $amount, $code], ',', '"', '');
    }
    fputcsv($csv, ['alice', 'target', 'manual plan', 'bank-receipt', 'date', 'time', 'درحال بررسی', '', '', 'خرید'], ',', '"', '');
    fclose($csv);
    file_put_contents($ordersPath, json_encode($items));

    $orders = pnvPendingCheckouts('alice');
    if(count($orders['خرید']) !== 3
        || !isset($orders['خرید']['received-buy'])
        || array_keys($orders['تمدید']) !== ['waiting-renew', 'processing-renew']
        || !$orders['تمدید']['waiting-renew']['awaiting_payment']
        || $orders['تمدید']['processing-renew']['awaiting_payment']){
        throw new RuntimeException('Pending checkout list includes an incorrect payment');
    }

    $manual = array_values($orders['خرید'])[2];
    if($manual['instant_id'] !== '' || !str_starts_with($manual['id'], 'manual-')){
        throw new RuntimeException('Manual checkout should open in read-only payment view');
    }

    $_GET['pending'] = 'waiting-renew';
    if(pnvResumeCheckout('alice', 'تمدید')['instant_id'] !== 'waiting-renew'){
        throw new RuntimeException('Resume did not select the original renewal');
    }
}
finally{
    unlink($paymentsPath);
    unlink($ordersPath);
}

echo "ok\n";
