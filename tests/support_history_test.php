<?php
require_once dirname(__DIR__).'/admin/support-history.php';
function historyCheck($ok, $label){
    if (!$ok) throw new RuntimeException($label);
    echo "PASS $label\n";
}
$link='https://vip3.example.org:2096/sub/testSubscription001';
$buy=['demo','Panah4','۵۰ گیگ - ۲۷۵ هزار تومان','AUTO-9790','1405/09/05','21:28','تایید شد',$link,1795715000,'خرید','',0,2749790,9790];
$renew=array_replace($buy,[1=>$link,4=>'1405/10/01',5=>'18:58',8=>1797953236,9=>'تمدید']);
$pending=array_replace($renew,[4=>'',5=>'',6=>'درحال بررسی',7=>'',8=>1797958000]);
$failed=array_replace($pending,[8=>1797960000]);
$order=['user'=>'demo','type'=>'تمدید','sub'=>$link,'plan'=>$renew[2],'created_at'=>$failed[8],
    'code'=>9790,'amount'=>2749790,'matched_amount'=>2749790,'matched_text'=>'sample',
    'payment_received_at'=>1797960060,'status'=>'payment_received_provision_failed'];
$rows=[$buy,$renew,$pending,$failed,array_replace($buy,[0=>'someone-else',1=>'private']),
    array_replace($buy,[1=>'free',7=>'',11=>100,12=>0])];
$groups=pnvSupportHistory('demo',$rows,[$order]);
historyCheck(count($groups['buys'])===2 && count($groups['renews'])===3,'separate per-user history');
historyCheck(count($groups['deposits'])===3,'exclude pending, free and unrelated payments');
historyCheck($groups['deposits'][0]['label']==='دریافت' && !$groups['deposits'][0]['approved'],'received but delivery failed');
historyCheck($groups['deposits'][1]['clock']['date']==='1405/10/01','newest first by payment date');
historyCheck($groups['deposits'][1]['name']==='Panah4' && $groups['renews'][0]['link']===$link,'renewal and deposit association');
historyCheck(!pnvSupportHistory('demo',[$failed],[array_replace($order,['user'=>'other'])])['deposits'],'foreign receipt ignored');
historyCheck(!pnvSupportHistory('demo',[$failed],[$order,$order])['deposits'],'ambiguous receipt ignored');
