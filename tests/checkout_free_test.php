<?php
// Isolate all files and simulate the remote provisioning boundary.
$dir = sys_get_temp_dir().'/pnv-free-'.bin2hex(random_bytes(6));
mkdir($dir.'/db',0700,true);
register_shutdown_function(function() use ($dir){
    foreach(glob("$dir/db/*") as $file) unlink($file);
    rmdir("$dir/db");
    foreach(glob("$dir/*") as $file) unlink($file);
    rmdir($dir);
});
foreach(['instant_pay_lib','checkout_free','coupon_lib','campaign_lib','plan_ui_lib','pnv_date_bootstrap','date_lib','bale_lib'] as $name){
    copy(__DIR__."/../$name.php","$dir/$name.php");
}
file_put_contents("$dir/xui_lib.php","<?php\n");
function xuiLoadPayments(){ return $GLOBALS['rows'] ?? []; }
function xuiSavePayments($rows){ $GLOBALS['rows']=$rows; return true; }
function xuiApprovePaymentIndex($i,$type){
    global $calls,$outcome,$rows;
    ++$calls;
    if($outcome === 'failed') return ['ok'=>false,'error'=>'unavailable'];
    $rows[$i][6]='تایید شد';
    $rows[$i][7]='https://example.test/sub/demo123456';
    return ['ok'=>true,'link'=>$rows[$i][7],'renew_outcome'=>$outcome];
}
function verifyFree($test,$label){
    if(!$test) throw new Exception($label);
    echo "PASS $label\n";
}
putenv("PNV_INSTANT_PAYMENTS_PATH=$dir/db/orders.json");
putenv("PNV_LOCKS_DIR=$dir/db");
foreach(['instant_pay_lib','checkout_free','coupon_lib','campaign_lib'] as $name) require_once "$dir/$name.php";
$plans=[['name'=>'20 گیگ','price'=>300,'days'=>'نامحدود']];
$plan=pnvPlanOptionValue($plans[0]);
$input=['type'=>'خرید','plan'=>$plan,'coupon_code'=>'GIFT','request_id'=>str_repeat('a',32),'subname'=>'test123','sub'=>'demo123456'];
$regular=['user'=>'demo','type'=>'خرید','subname'=>'test123','plan'=>$plan,'plans'=>$plans,'card'=>'1234'];
$codes=[];
foreach(['GIFT'=>100,'RENEW'=>100,'PART'=>50,'FIX'=>300,'EXPIRED'=>100] as $code=>$value){
    $codes[]=['id'=>$code,'code'=>$code,'value'=>$value,'type'=>$code==='FIX'?'fixed':'percent',
        'status'=>'active','max_uses'=>$code==='GIFT'?1:0,'expires_at'=>$code==='EXPIRED'?1:0];
}
campaignDiscountCodesSave($codes);
verifyFree(instantPayBuildAmountRial(0,1230)===0,'zero stays zero');
$calls=0;
$outcome='buy';
foreach(['EXPIRED','PART','BAD'] as $bad){
    $r=checkoutRedeemFree('demo',['coupon_code'=>$bad,'discount_percent'=>100,'amount'=>0]+$input,$plans);
    verifyFree(!$r['ok'] && !$calls && !xuiLoadPayments(),"reject $bad");
}
$r=instantPayCreate($regular+['discount_percent'=>100,'coupon_code'=>'GIFT']);
verifyFree(!$r['ok'] && !xuiLoadPayments(),'no ten-rial fallback on old create');
$r=checkoutRedeemFree('demo',$input,$plans);
verifyFree($r['ok'] && $r['item']['amount']===0 && $r['item']['status']==='paid' && !empty($r['item']['link']),'free purchase');
verifyFree(instantPayOrderBindsCsv(instantPayLoad()[0],$rows[0]) && $rows[0][12]===0,'zero invoice binding');
verifyFree(campaignDiscountUsageCounts('GIFT')['confirmed']===1,'coupon confirmed');
verifyFree(checkoutRedeemFree('demo',$input,$plans)['ok'] && $calls===1,'replay returns original result');
verifyFree(!checkoutRedeemFree('demo',['request_id'=>str_repeat('b',32)]+$input,$plans)['ok'] && $calls===1,'usage limit');
foreach(['reserved','renewed','failed'] as $i=>$outcome){
    $renew=['type'=>'تمدید','request_id'=>str_repeat((string)($i+1),32),'coupon_code'=>$i===1?'FIX':'RENEW']+$input;
    $r=checkoutRedeemFree('demo',$renew,$plans);
    verifyFree($outcome==='failed' ? !$r['ok'] : ($r['item']['renew_outcome']??'')===$outcome, "renew $outcome");
}
verifyFree(!checkoutRedeemFree('demo',$renew,$plans)['ok'] && $calls===4,'no duplicate after failed delivery');
$outcome='buy';
couponSaveCoupons([['code'=>'OWNER','percent'=>100,'owner'=>'demo']]);
$r=checkoutRedeemFree('demo',['coupon_code'=>'OWNER','request_id'=>str_repeat('c',32)]+$input,$plans);
verifyFree($r['ok'] && couponLoadCoupons()[0]['used'],'referral coupon consumed');
$r=instantPayCreate($regular+['discount_percent'=>50,'coupon_code'=>'PART']);
verifyFree($r['ok'] && $r['item']['status']==='waiting' && $r['item']['amount']>0 && $calls===5,'partial discount stays payable');
