<?php
declare(strict_types=1);
require __DIR__.'/inbox.php';
require __DIR__.'/payment.php';
$dateLib=is_file(__DIR__.'/../../date_lib.php')?__DIR__.'/../../date_lib.php':'/var/www/html/date_lib.php';
require $dateLib;
function check(bool $ok,string $label): void{if(!$ok)throw new RuntimeException('FAIL '.$label);echo "OK $label\n";}
$now=pnvParseJalaliDateTime('1405/09/26 12:38');
$at=pnvParseJalaliDateTime('1405/09/26 10:37');
$account='123456789012';$card='1234567812345678';
$body="واریز به حساب: $account\n1,494,310+\n1405/09/26\n10:37\nمانده: 38,795,209 ریال";
$s=dsInitial();$key=dsPair($s,$now-60);
dsPaySavePolicy($s,$account,$card,true,false,$now);
$p=dsPayPolicy($s);$n=dsPayNotice($body,$p);
check($n!==null&&$n['amount']===1494310&&$n['at']===$at&&$n['balance']===38795209,'real-format account notification, suffix plus, date and balance');
check(dsAmount($body)===1494310,'inbox parses suffix plus');
$cardBody=str_replace("به حساب: $account","به کارت: 5678",$body);
$cardBody=str_replace('1,494,310+','+1,494,310',$cardBody);
check(dsPayNotice($cardBody,$p)['key']===$n['key'],'canonical dedup across account/card and plus direction');
check(dsPayNotice(str_replace($account,'9876543210',$body),$p)===null,'foreign account rejected');
check(dsPayNotice(str_replace('1405/09/26','1405/13/26',$body),$p)===null,'invalid calendar date rejected');
check(dsPayNotice($body."\n+1,000,000",$p)===null,'multiple positive amounts rejected');
check(dsPayNotice(str_replace('مانده:','مبلغ:',$body),$p)===null,'missing balance rejected');
check(dsPayNotice($body."\nرمز ورود 1234",$p)===null,'OTP rejected');
$o=['id'=>'order1','user'=>'example','type'=>'تمدید','plan'=>'20 GB','sub'=>'example-sub','code'=>4310,'amount'=>1494310,'currency'=>'rial','card'=>$card,'created_at'=>$at-60,'expires_at'=>$at+1800,'status'=>'waiting','csv_index'=>0];
$row=['example','example-sub','20 GB','AUTO-4310','','','درحال بررسی','',$at-60,'تمدید','',0,1494310,4310];
check(dsPayCsvMatches($o,$row),'exact renewal row binding');
$badRow=$row;$badRow[8]++;
check(!dsPayCsvMatches($o,$badRow),'CSV wrong created date rejected');
$badRow=$row;$badRow[1]='other-sub';
check(!dsPayCsvMatches($o,$badRow),'CSV wrong subscription rejected');
$second=$o;$second['id']='order2';
check(dsPayDecision([$o,$second],$p,$n,$now,86400)['result']==='ambiguous_payment','multiple exact candidates rejected');
$later=$o;$later['created_at']=$at+1;
check(dsPayDecision([$later],$p,$n,$now,86400)['result']==='unmatched_payment','deposit cannot pay later order');
$wrong=$o;$wrong['card']='1111222233334444';
check(dsPayDecision([$wrong],$p,$n,$now,86400)['result']==='unmatched_payment','wrong destination card rejected');
$old=$o;$old['id']='used';$old['status']='paid';$old['paid_at']=$at+5;$old['matched_text']=$cardBody;
check(dsPayDecision([$o,$old],$p,$n,$now,86400)['result']==='already_confirmed','legacy matching evidence prevents second order approval');
$old['matched_text']='';
check(dsPayDecision([$o,$old],$p,$n,$now,86400)['result']==='ambiguous_payment','unattributed earlier same amount blocks approval');
$event=['type'=>'manual_verified','event_id'=>str_repeat('a',64),'body'=>$body,'bank_verified'=>true];
check(dsAccept($s,$key,$event,$now)[1]['status']==='received'&&$s['messages'][0]['verified_manual']===true,'explicit manual request stored');
$unverified=$event;$unverified['bank_verified']=false;$unverified['event_id']=str_repeat('b',64);
check(dsAccept($s,$key,$unverified,$now)[0]===400,'unverified execution request rejected');
$orders=[$o];$rows=[$row];$calls=0;$mode='success';
$runtime=[
 'state'=>function(callable $fn,bool $write=true)use(&$s){return $fn($s);},
 'lock'=>fn(callable $fn)=>$fn(),
 'orders'=>function()use(&$orders){return ['available'=>true,'orders'=>$orders];},
 'grace'=>fn()=>86400,
 'rows'=>function()use(&$rows){return $rows;},
 'approve'=>function(string $id,array $meta)use(&$orders,&$calls,&$mode,$now){
    $calls++;
    if($mode==='unknown')return ['ok'=>true]; // generic success alone must not confirm
    foreach($orders as &$x){if($x['id']===$id){$x['matched_text']=$meta['text'];$x['payment_received_at']=$now;$x['status']=$mode==='fail'?'payment_received_provision_failed':'paid';if($mode!=='fail')$x['paid_at']=$now;}}unset($x);
    return ['ok'=>$mode!=='fail'];
 }
];
$r=dsPayExecute($key,$event,$now,$runtime);
check($r['result']==='confirmed'&&$calls===1,'manual renewal calls existing engine and checks persisted paid state');
$r=dsPayExecute($key,$event,$now,$runtime);
check($r['result']==='already_confirmed'&&$calls===1,'manual duplicate never calls engine again');
$sms=['type'=>'sms','event_id'=>str_repeat('c',64),'sender'=>'POSTBANK','received_at'=>$now,'body'=>$cardBody];
check(dsPayExecute($key,$sms,$now,$runtime)['result']==='payment_disabled'&&$calls===1,'automatic mode disabled independently');
dsPaySavePolicy($s,$account,$card,true,true,$at-120);
check(dsPayExecute($key,$sms,$now,$runtime)['result']==='already_confirmed'&&$calls===1,'automatic and manual routes share dedup');
$orders=[$o];$mode='unknown';$s['payment_claims']=[];$calls=0;
$r=dsPayExecute($key,$event,$now,$runtime);
check($r['result']==='previous_attempt'&&$calls===1,'unknown engine outcome not confirmed');
check(dsPayExecute($key,$event,$now,$runtime)['result']==='previous_attempt'&&$calls===1,'unknown engine outcome never rerun');
$s['payment_claims']=[];$mode='fail';
check(dsPayExecute($key,$event,$now,$runtime)['result']==='provision_failed'&&$calls===2,'provision failure distinguished from paid');
$buy=$o;$buy['id']='buy';$buy['type']='خرید';$buy['subname']='newconfig';$buy['code']=4310;
$rows=[$row];$rows[0][1]='newconfig';$rows[0][9]='خرید';
$orders=[$buy];$s['payment_claims']=[];$mode='success';
check(dsPayExecute($key,$event,$now,$runtime)['result']==='confirmed'&&$calls===3,'purchase uses same verified existing approval engine');
$orders=[$o];$rows=[$row];$s['payment_claims']=[];$mode='success';
dsPaySavePolicy($s,$account,$card,false,true,$at-120);
check(dsPayExecute($key,$sms,$now,$runtime)['result']==='confirmed'&&$calls===4,'new automatic bank SMS calls engine');
$orders=[$o];$s['payment_claims']=[];
dsPaySavePolicy($s,$account,$card,false,false,$now);
dsPaySavePolicy($s,$account,$card,false,true,$now);
check(dsPayExecute($key,$sms,$now,$runtime)['result']==='payment_outside_window'&&$calls===4,'enabling auto never replays old SMS');
check(dsPayExecute(str_repeat('f',64),$event,$now,$runtime)['result']==='review'&&$calls===4,'invalid key never calls engine');
echo "ALL DIRECT PAYMENT TESTS PASSED\n";
