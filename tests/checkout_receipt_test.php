<?php
$dir = sys_get_temp_dir().'/pnv-receipt-'.bin2hex(random_bytes(6));
mkdir($dir,0700);
putenv('PNV_LOCKS_DIR='.$dir);
putenv('PNV_INSTANT_PAYMENTS_PATH='.$dir.'/orders.json');
require_once __DIR__.'/../instant_pay_lib.php';
require_once __DIR__.'/../checkout_receipt_lib.php';
function receiptAssert($ok) {
    if (!$ok) throw new RuntimeException('receipt check failed at '.debug_backtrace()[0]['line']);
}
try {
    $o=['id'=>'test','user'=>'demo','created_at'=>1000,'code'=>1234,'amount'=>2001234,
        'type'=>'تمدید','status'=>'paid','sub'=>'example','renew_outcome'=>'reserved'];
    $row=['demo','example','','AUTO-1234','','','تایید شد','',1000,'تمدید','','',2001234,1234];
    file_put_contents(instantPayPath(),json_encode([$o]));
    receiptAssert(str_contains(checkoutReceiptBadge($row),'ثبت نشده'));
    receiptAssert(!checkoutReceiptRecord($o,'other','displayed','reserved'));
    receiptAssert(!checkoutReceiptRecord(array_replace($o,['status'=>'waiting']),'demo','displayed','reserved'));
    receiptAssert(!checkoutReceiptRecord($o,'demo','displayed','renewal'));
    receiptAssert(!checkoutReceiptRecord($o,'demo','paid','reserved'));
    receiptAssert(!file_exists(checkoutReceiptPath($o)));
    receiptAssert(!checkoutReceiptRecord($o,'demo','acknowledged','reserved'));
    receiptAssert(!str_contains(checkoutReceiptBadge($row),'نمایش پیام'));
    receiptAssert(checkoutReceiptRecord($o,'demo','displayed','reserved'));
    $first=file_get_contents(checkoutReceiptPath($o));
    receiptAssert(checkoutReceiptRecord($o,'demo','displayed','reserved'));
    receiptAssert(file_get_contents(checkoutReceiptPath($o))===$first);
    receiptAssert(str_contains(checkoutReceiptBadge($row),'نمایش مرحله سوم · پیام رزرو'));
    receiptAssert(!str_contains(checkoutReceiptBadge($row),'متوجه شدم'));
    receiptAssert(checkoutReceiptBadge(array_replace($row,[0=>'other']))==='');
    receiptAssert(instantPayLoad()===[$o]);
    echo "Receipt tests OK\n";
} finally {
    foreach(glob($dir.'/*') as $f) unlink($f);
    rmdir($dir);
}
