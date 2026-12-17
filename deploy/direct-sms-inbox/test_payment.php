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
$sameMinute=$o;$sameMinute['created_at']=$at+22;$sameMinute['expires_at']=$at+1822;$sameMinute['status']='expired';
check($n['latest_at']===$at+59,'minute-only notice preserves timestamp uncertainty');
check(dsPayDecision([$sameMinute],$p,$n,$now,86400)['result']==='ready','expired order created 22 seconds into notice minute accepted inside grace');
$later=$o;$later['created_at']=$at+60;
check(dsPayDecision([$later],$p,$n,$now,86400)['result']==='unmatched_payment','deposit cannot pay order created in next minute');
$precise=dsPayNotice(str_replace('10:37','10:37:10',$body),$p);
check($precise!==null&&$precise['at']===$at+10&&$precise['latest_at']===$at+10&&$precise['key']===$n['key'],'explicit seconds respected without changing dedup identity');
check(dsPayDecision([$sameMinute],$p,$precise,$now,86400)['result']==='unmatched_payment','exact-second notice cannot pay later order in same minute');
check(dsPayNotice(str_replace('10:37','10:37:60',$body),$p)===null,'invalid seconds rejected');
check(dsPayDecision([$sameMinute],$p,$n,$at+21,86400)['result']==='unmatched_payment','future order rejected even within same minute');
check(dsPayDecision([$sameMinute],$p,$n,$sameMinute['expires_at']+86401,86400)['result']==='unmatched_payment','expired grace remains enforced');
$otherSameMinute=$sameMinute;$otherSameMinute['id']='other-same-minute';
check(dsPayDecision([$sameMinute,$otherSameMinute],$p,$n,$now,86400)['result']==='ambiguous_payment','same-minute competing orders rejected');
$wrong=$o;$wrong['card']='1111222233334444';
check(dsPayDecision([$wrong],$p,$n,$now,86400)['result']==='unmatched_payment','wrong destination card rejected');
$old=$o;$old['id']='used';$old['status']='paid';$old['paid_at']=$at+5;$old['matched_text']=$cardBody;
check(dsPayDecision([$o,$old],$p,$n,$now,86400)['result']==='already_confirmed','legacy matching evidence prevents second order approval');
$old['matched_text']='';
check(dsPayDecision([$o,$old],$p,$n,$now,86400)['result']==='ambiguous_payment','unattributed earlier same amount blocks approval');
// Dashboard renewal: no SMS saved, but the original order and persisted provisioning match.
$panel=$o;$panel['id']='panel-renew';$panel['status']='paid';$panel['paid_at']=$at+1361;$panel['provision_synced_at']=$at+1361;$panel['renew_outcome']='renewed';$panel['link']='https://example.invalid/sub/abc123';
$panelRow=$row;$panelRow[6]='تایید شد';$panelRow[7]=$panel['link'];
$bind=fn($item,$r)=>$r[0]===$item['user']&&$r[3]==='AUTO-4310'&&(int)$r[8]===$item['created_at']&&(int)$r[12]===$item['amount'];
$proof=fn($r,$item)=>['ok'=>true,'link'=>$r[7]];
$verified=fn($item)=>dsPayVerifyPanelRenewal($item,[$panelRow],$bind,$proof);
check($verified($panel),'unique confirmed CSV and provision evidence required');
check(!dsPayVerifyPanelRenewal($panel,[$panelRow,$panelRow],$bind,$proof),'duplicate confirmed rows rejected');
check(!dsPayVerifyPanelRenewal($panel,[$panelRow],$bind,fn()=>['ok'=>false]),'missing provision proof rejected');
check(!dsPayVerifyPanelRenewal($panel,[$panelRow],$bind,fn()=>['ok'=>true,'link'=>'other']),'different provision link rejected');
$d=dsPayDecision([$panel],$p,$n,$now,86400,$verified);
check($d['result']==='already_confirmed'&&$d['confirmation_basis']==='verified_panel_renewal'&&$d['order']['id']==='panel-renew','verified earlier dashboard renewal reported separately from SMS attribution');
check(dsPayDecision([$panel],$p,$n,$now,86400)['result']==='ambiguous_payment','dashboard renewal without proof remains ambiguous');
check(dsPayDecision([$panel,$o],$p,$n,$now,86400,$verified)['result']==='ambiguous_payment','competing open order remains ambiguous');
$panel2=$panel;$panel2['id']='other-paid';
check(dsPayDecision([$panel,$panel2],$p,$n,$now,86400,$verified)['result']==='ambiguous_payment','competing prior renewals remain ambiguous');
$early=$panel;$early['paid_at']=$at-1;
check(dsPayDecision([$early],$p,$n,$now,86400,$verified)['result']==='ambiguous_payment','renewal before bank notice not attributed');
$foreign=$panel;$foreign['card']='1111222233334444';
check(dsPayDecision([$foreign],$p,$n,$now,86400,$verified)['result']==='ambiguous_payment','different destination stays ambiguous');
$notSynced=$panel;unset($notSynced['provision_synced_at']);
check(dsPayDecision([$notSynced],$p,$n,$now,86400,$verified)['result']==='ambiguous_payment','missing dashboard synchronization marker stays ambiguous');
$invalid=$panel;$invalid['matched_text']='unparseable evidence';
check(dsPayDecision([$invalid],$p,$n,$now,86400,$verified)['result']==='ambiguous_payment','conflicting bank evidence not overridden');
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
$orders=[$panel];$runtime['verify_panel_renewal']=$verified;
$r=dsPayExecute($key,$event,$now,$runtime);
check($r['result']==='already_confirmed'&&$r['confirmation_basis']==='verified_panel_renewal'&&$calls===0&&empty($s['payment_claims']),'verified panel report never calls approval or creates payment claim');
$m=$s['messages'][0];$m['execution']=$r;
$report=dsMessageReport($m,[$panel],[$m],true);
check($report['result']==='already_confirmed'&&$report['execution']['confirmation_basis']==='verified_panel_renewal','conversation retains prior verified renewal reason');
$orders=[$o];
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
$buy=$sameMinute;$buy['id']='buy';$buy['type']='خرید';$buy['subname']='newconfig';$buy['code']=4310;
$rows=[$row];$rows[0][1]='newconfig';$rows[0][9]='خرید';$rows[0][8]=$buy['created_at'];
$orders=[$buy];$s['payment_claims']=[];$mode='success';
check(dsPayExecute($key,$event,$now,$runtime)['result']==='confirmed'&&$calls===3,'expired same-minute purchase uses existing approval engine');
$orders=[$o];$rows=[$row];$s['payment_claims']=[];$mode='success';
dsPaySavePolicy($s,$account,$card,false,true,$at-120);
check(dsPayExecute($key,$sms,$now,$runtime)['result']==='confirmed'&&$calls===4,'new automatic bank SMS calls engine');
$orders=[$o];$s['payment_claims']=[];
dsPaySavePolicy($s,$account,$card,false,false,$now);
dsPaySavePolicy($s,$account,$card,false,true,$now);
check(dsPayExecute($key,$sms,$now,$runtime)['result']==='payment_outside_window'&&$calls===4,'enabling auto never replays old SMS');
check(dsPayExecute(str_repeat('f',64),$event,$now,$runtime)['result']==='review'&&$calls===4,'invalid key never calls engine');
echo "ALL DIRECT PAYMENT TESTS PASSED\n";
