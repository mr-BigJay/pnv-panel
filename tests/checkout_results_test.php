<?php
$dir = sys_get_temp_dir().'/pnv-results-'.bin2hex(random_bytes(6));
mkdir($dir,0700);
putenv('PNV_LOCKS_DIR='.$dir);
putenv('PNV_INSTANT_PAYMENTS_PATH='.$dir.'/orders.json');
putenv('PNV_PAYMENTS_CSV_PATH='.$dir.'/rows.csv');
require_once __DIR__.'/../instant_pay_lib.php';
require_once __DIR__.'/../checkout_receipt_lib.php';
function verifyResult($ok) {
    if (!$ok) throw new RuntimeException('check failed at '.debug_backtrace()[0]['line']);
}
try {
    $now = time();
    $fp = fopen($dir.'/rows.csv','w');
    $orders = [];
    foreach ([0,40,172800,172801,20,30] as $i=>$age) {
        $user = $i===4 ? 'other' : 'demo';
        $code = 1230+$i;
        $type = $i===1 ? 'خرید' : 'تمدید';
        $created = $now-$age-600;
        $link = 'https://example.test/sub/test'.$i;
        $sub = $i===1 ? 'sample' : $link;
        $orders[] = ['user'=>$user,'id'=>'id'.$i,'type'=>$type,'created_at'=>$created,
            'status'=>$i===0?'expired':'paid','code'=>$code,'amount'=>2001234,'sub'=>$sub,'subname'=>$sub];
        $row = [$user,$sub,'50GB','AUTO-'.$code,'','','تایید شد',$link,$created,$type,'',0,2001234,$code];
        fputcsv($fp,$row);
        if (!$i) $first = $row;
        xuiRenewProvisionStoreWrite(xuiPaymentRowProvisionKey($row),[
            'transaction_id'=>xuiPaymentRowTransactionId($row),'state'=>$i===5?'processing':'done',
            'done_at'=>$now-$age,'result'=>['ok'=>true,'link'=>$link,'renew_outcome'=>$i===0?'reserved':'renewed']
        ]);
    }
    fclose($fp);
    file_put_contents(instantPayPath(),json_encode($orders));
    verifyResult(checkoutRecoveredView($orders[0])['renew_outcome']==='reserved');
    verifyResult(checkoutRecoveredView($orders[5])===null);
    $rows = checkoutMissingResults('demo',$now);
    verifyResult(array_column($rows,'kind')===['reserved','purchase','renewal']);
    verifyResult(!str_contains(json_encode($rows),'example.test'));
    verifyResult(str_contains(checkoutReceiptBadge($first),'aria-checked="true" aria-label="Delivered'));
    verifyResult(!checkoutReceiptRecord($orders[0],'other','displayed','reserved'));
    verifyResult(checkoutReceiptRecord($orders[0],'demo','displayed','reserved'));
    verifyResult(array_column(checkoutMissingResults('demo',$now),'id')===['id1','id2']);
    verifyResult(instantPayLoad()===$orders);
    echo "Recovery OK\n";
} finally {
    foreach(glob($dir.'/*') as $f) unlink($f);
    rmdir($dir);
}
