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
$wrong=$o;$wrong['id']='other-card';$wrong['card']='1111222233334444';
check(dsPayDecision([$wrong],$p,$n,$now,86400)['result']==='ready','unique order may use another registered receiving bank');
check(dsPayDecision([$wrong,$o],$p,$n,$now,86400)['result']==='ambiguous_payment','checkout card cannot break an amount tie');
$free=$wrong;$free['free_request']='free';
check(dsPayDecision([$free],$p,$n,$now,86400)['result']==='unmatched_payment','free order never consumes a bank notice');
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
check(dsPayDecision([$foreign],$p,$n,$now,86400,$verified)['result']==='already_confirmed','verified panel renewal on another card is not executed again');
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
// V0.7.3: manual purchase completed in CSV/provision, while JSON remains expired.
$staleBuy=$o;$staleBuy['id']='stale-buy';$staleBuy['type']='خرید';$staleBuy['subname']='newconfig';$staleBuy['status']='expired';
$staleBuy['created_at']=$at-40;$staleBuy['expires_at']=$at+1760;
$confirmedBuyRow=$row;$confirmedBuyRow[1]='newconfig';$confirmedBuyRow[9]='خرید';$confirmedBuyRow[8]=$at-40;$confirmedBuyRow[6]='تایید شد';$confirmedBuyRow[7]='https://example.invalid/sub/buy123';
$txn=fn($r)=>hash('sha256',implode('|',[$r[0],$r[3],$r[8],$r[12],$r[9]]));
$buyStore=['state'=>'done','done_at'=>$at+1200,'transaction_id'=>$txn($confirmedBuyRow),'result'=>['ok'=>true,'link'=>$confirmedBuyRow[7]]];
$read=fn($k)=>$k===$buyStore['transaction_id']?$buyStore:null;
$verifiedBuy=dsPayVerifiedPanelOrder($staleBuy,[$confirmedBuyRow],$read,$txn,$now);
check($verifiedBuy!==null&&$verifiedBuy['status']==='paid'&&$verifiedBuy['paid_at']===$at+1200&&$staleBuy['status']==='expired','stale purchase projected as completed without changing order');
$verifyBuy=fn($item)=>dsPayVerifiedPanelOrder($item,[$confirmedBuyRow],$read,$txn,$now);
$d=dsPayDecision([$staleBuy],$p,$n,$now,86400,$verifyBuy);
check($d['result']==='already_confirmed'&&$d['confirmation_basis']==='verified_panel_purchase','expired JSON purchase already completed in panel');
check(dsPayDecision([$staleBuy,$o],$p,$n,$now,86400,$verifyBuy)['result']==='ambiguous_payment','confirmed purchase with competing open order remains ambiguous');
check(dsPayVerifiedPanelOrder($staleBuy,[$confirmedBuyRow,$confirmedBuyRow],$read,$txn,$now)===null,'duplicate purchase rows rejected');
$wrongTarget=$confirmedBuyRow;$wrongTarget[1]='otherconfig';
check(dsPayVerifiedPanelOrder($staleBuy,[$wrongTarget],$read,$txn,$now)===null,'wrong purchase target rejected');
$wrongStore=$buyStore;$wrongStore['transaction_id']='wrong';
check(dsPayVerifiedPanelOrder($staleBuy,[$confirmedBuyRow],fn()=> $wrongStore,$txn,$now)===null,'wrong provisioning transaction rejected');
$failedStore=$buyStore;$failedStore['state']='failed';
check(dsPayVerifiedPanelOrder($staleBuy,[$confirmedBuyRow],fn()=> $failedStore,$txn,$now)===null,'failed provision cannot appear confirmed');
$wrongLink=$buyStore;$wrongLink['result']['link']='https://example.invalid/sub/other';
check(dsPayVerifiedPanelOrder($staleBuy,[$confirmedBuyRow],fn()=> $wrongLink,$txn,$now)===null,'mismatched subscription result rejected');
$futureStore=$buyStore;$futureStore['done_at']=$now+1;
check(dsPayVerifiedPanelOrder($staleBuy,[$confirmedBuyRow],fn()=> $futureStore,$txn,$now)===null,'future completion rejected');
$staleRenew=$panel;$staleRenew['status']='expired';unset($staleRenew['paid_at'],$staleRenew['provision_synced_at'],$staleRenew['link']);
$renewStore=['state'=>'done','done_at'=>$at+1300,'transaction_id'=>$txn($panelRow),'result'=>['ok'=>true,'link'=>$panelRow[7]]];
$readRenew=fn($k)=>$k===$renewStore['transaction_id']?$renewStore:null;
$verifyRenew=fn($item)=>dsPayVerifiedPanelOrder($item,[$panelRow],$readRenew,$txn,$now);
check(dsPayDecision([$staleRenew],$p,$n,$now,86400,$verifyRenew)['confirmation_basis']==='verified_panel_renewal','stale JSON renewal also recognized');
dsPaySavePolicy($s,$account,$card,true,false,$now);
$orders=[$staleBuy];$rows=[$confirmedBuyRow];$callsBefore=$calls;$claimsBefore=$s['payment_claims'];
$runtime['verify_panel_order']=fn($item,$r,$t)=>dsPayVerifiedPanelOrder($item,$r,$read,$txn,$t);
$r=dsPayExecute($key,$event,$now,$runtime);
check($r['result']==='already_confirmed'&&$r['order']['id']==='stale-buy'&&$calls===$callsBefore&&$s['payment_claims']===$claimsBefore,'prior manual purchase never invokes engine or creates claim');
$m=$s['messages'][0];$m['execution']=dsPayResult('order_binding_failed');
$feedData=['view'=>'messages','page'=>1,'since'=>$at-300,'inbox'=>[$m]];
$snapshot=['available'=>true,'orders'=>[$staleBuy]];
$feed=dsPayBuildVerifiedFeed($feedData,$snapshot,$now,$p,$rows,$read,$txn,86400);
check($feed['items'][0]['result']==='already_confirmed'&&$feed['items'][0]['order']['id']==='stale-buy'&&$snapshot['orders'][0]['status']==='expired','refresh repairs previous binding-error display without mutation or replay');
$feedData['view']='confirmed';
$feed=dsPayBuildVerifiedFeed($feedData,$snapshot,$now,$p,$rows,$read,$txn,86400);
check($feed['total']===1&&$feed['items'][0]['id']==='stale-buy','confirmed tab includes verified stale JSON purchase');
$recovered=$o;$recovered['id']='recovered';$recovered['status']='paid';$recovered['paid_at']=$now;$recovered['matched_text']=$cardBody;
$m['execution']=dsPayResult('previously_received',$recovered);
$feedData=['view'=>'messages','page'=>1,'since'=>$at-300,'inbox'=>[$m]];
$feed=dsPayBuildVerifiedFeed($feedData,['available'=>true,'orders'=>[$recovered]],$now,$p,[],fn()=>null,$txn,86400);
check($feed['items'][0]['result']==='already_confirmed','recovered prior failure updates even across canonical SMS variants');
$m['verified_manual']=false;$m['execution']=dsPayResult('order_binding_failed');$feedData['inbox']=[$m];
$feed=dsPayBuildVerifiedFeed($feedData,$snapshot,$now,$p,$rows,$read,$txn,86400);
check($feed['items'][0]['result']==='order_binding_failed','unverified manual review is not upgraded to payment confirmation');
// V0.8 multi-bank profiles. Fixtures are synthetic, not real bank formats or transactions.
$bankState=dsInitial();$bankKey=dsPair($bankState,$at-120);
dsPaySavePolicy($bankState,$account,$card,true,true,$at-100);
$legacyBefore=dsPayPolicy($bankState);
$bankAccount='987654321012';$bankCard='1111222233339999';$bankSender='BANKTEST';
$bankBody=str_replace([$account,'1,494,310','38,795,209'],[$bankAccount,'1,234,560','10,234,560'],$body);
$bankId=dsPaySaveBank($bankState,'','Example bank',$bankSender,$bankAccount,$bankCard,'review',false,false,'',$at-100);
check(dsPayPolicy($bankState)===$legacyBefore&&count(dsPayProfiles($bankState))===2,'additional bank preserves original PostBank policy');
check(dsPaySelectProfile(dsPayProfiles($bankState),$bankBody,$bankSender)['result']==='review','new bank review mode never resolves a financial profile');
$bankEvent=['type'=>'sms','event_id'=>str_repeat('d',64),'sender'=>$bankSender,'received_at'=>$at+20,'body'=>$bankBody];
check(dsAccept($bankState,$bankKey,$bankEvent,$at+21)[1]['status']==='received'&&$bankState['messages'][0]['sender']==='BANKTEST','registered additional sender accepted and stored');
$unknown=$bankEvent;$unknown['event_id']=str_repeat('e',64);$unknown['sender']='UNKNOWNBANK';
check(dsAccept($bankState,$bankKey,$unknown,$at+22)[0]===422,'unregistered sender rejected');
$otp=$bankEvent;$otp['event_id']=str_repeat('f',64);$otp['body']='رمز ورود 1234';
check(dsAccept($bankState,$bankKey,$otp,$at+22)[0]===422,'additional bank OTP rejected');
$throws=function(callable $fn,string $code):bool{try{$fn();return false;}catch(InvalidArgumentException $e){return $e->getMessage()===$code;}};
check($throws(fn()=>dsPaySaveBank($bankState,$bankId,'Example',$bankSender,$bankAccount,$bankCard,'review',false,true,'',$at-100),'review_only_bank'),'review-only profile cannot enable auto approval');
check($throws(fn()=>dsPaySaveBank($bankState,$bankId,'Example',$bankSender,$bankAccount,$bankCard,'structured',true,true,'invalid',$at-100),'sample_not_compatible'),'unsupported sample cannot activate financial processing');
check($throws(fn()=>dsPaySaveBank($bankState,'','Duplicate','OTHERBANK',$account,'1234567890123456','review',false,false,'',$at),'duplicate_bank_destination'),'duplicate destination account rejected');
check($throws(fn()=>dsPaySaveBank($bankState,'','Duplicate','OTHERBANK','123456789999',$card,'review',false,false,'',$at),'duplicate_bank_destination'),'duplicate destination card rejected');
dsPaySaveBank($bankState,$bankId,'Example bank',$bankSender,$bankAccount,$bankCard,'structured',true,true,$bankBody,$at-100);
$allBanks=dsPayProfiles($bankState);
$sel=dsPaySelectProfile($allBanks,$bankBody,$bankSender);
check($sel['policy']['id']===$bankId&&$sel['notice']['amount']===1234560,'compatible sample enables its own bank account and amount');
check(dsPaySelectProfile($allBanks,$bankBody,'POSTBANK')['result']==='bank_format_or_account','wrong sender cannot use another bank account');
check(dsPaySelectProfile($allBanks,$bankBody,null)['policy']['id']===$bankId,'manual notice selects unique destination');
check(dsPaySelectProfile($allBanks,$body,'POSTBANK')['notice']['key']===$n['key'],'legacy canonical dedup key unchanged');
$maskedBody=str_replace('به حساب: '.$bankAccount,'به کارت: 9999',$bankBody);
check(dsPaySelectProfile($allBanks,$maskedBody,$bankSender)['notice']['key']===$sel['notice']['key'],'new bank account and masked card share canonical transaction key');
$collisionId=dsPaySaveBank($bankState,'','Collision','COLLISION','555566667777','2222333344449999','review',false,false,'',$at-100);
check(dsPaySelectProfile(dsPayProfiles($bankState),$maskedBody,null)['result']==='ambiguous_payment','manual masked destination collision is blocked even with review-only profile');
check(dsPaySelectProfile(dsPayProfiles($bankState),$maskedBody,$bankSender)['policy']['id']===$bankId,'exact sender disambiguates different bank masked destinations');
unset($bankState['bank_profiles'][$collisionId]);
$bankOrder=$o;$bankOrder['id']='newbank-order';$bankOrder['code']=4560;$bankOrder['amount']=1234560;$bankOrder['card']=$bankCard;
$bankRow=$row;$bankRow[3]='AUTO-4560';$bankRow[12]=1234560;$bankRow[13]=4560;
$bankOrders=[$bankOrder];$bankRows=[$bankRow];$bankCalls=0;
$bankRuntime=[
 'state'=>function(callable $fn,bool $write=true)use(&$bankState){return $fn($bankState);},
 'lock'=>fn(callable $fn)=>$fn(),
 'orders'=>function()use(&$bankOrders){return ['available'=>true,'orders'=>$bankOrders];},
 'grace'=>fn()=>86400,
 'rows'=>function()use(&$bankRows){return $bankRows;},
 'approve'=>function(string $id,array $meta)use(&$bankOrders,&$bankCalls,$now){
    $bankCalls++;
    foreach($bankOrders as &$item)if($item['id']===$id){$item['status']='paid';$item['paid_at']=$now;$item['matched_text']=$meta['text'];}unset($item);
    return ['ok'=>true];
 }
];
$wrongSender=$bankEvent;$wrongSender['sender']='POSTBANK';
check(dsPayExecute($bankKey,$wrongSender,$now,$bankRuntime)['result']==='bank_format_or_account'&&$bankCalls===0,'wrong sender cannot invoke approval engine');
$bankState['bank_profiles'][$bankId]['auto']=false;
check(dsPayExecute($bankKey,$bankEvent,$now,$bankRuntime)['result']==='payment_disabled'&&$bankCalls===0,'per-bank auto switch enforced independently');
$bankState['bank_profiles'][$bankId]['auto']=true;
$bankState['bank_profiles'][$bankId]['enabled_at']=$at+1;
check(dsPayExecute($bankKey,$bankEvent,$now,$bankRuntime)['result']==='payment_outside_window'&&$bankCalls===0,'new bank cannot replay notice predating activation');
$bankState['bank_profiles'][$bankId]['enabled_at']=$at-100;
check(dsPayExecute($bankKey,$bankEvent,$now,$bankRuntime)['result']==='confirmed'&&$bankCalls===1,'new bank exact destination invokes existing engine once');
$manualBank=['type'=>'manual_verified','event_id'=>str_repeat('c',64),'body'=>$maskedBody,'bank_verified'=>true];
check(dsPayExecute($bankKey,$manualBank,$now,$bankRuntime)['result']==='already_confirmed'&&$bankCalls===1,'new bank manual and automatic modes share duplicate protection');
$bankFeedData=['view'=>'messages','page'=>1,'since'=>$at-300,'inbox'=>$bankState['messages']];
$bankFeed=dsPayBuildVerifiedFeed($bankFeedData,['available'=>true,'orders'=>$bankOrders],$now,dsPayPolicy($bankState),[],fn()=>null,$txn,86400,dsPayProfiles($bankState));
check($bankFeed['items'][0]['result']==='already_confirmed'&&$bankFeed['items'][0]['order']['id']==='newbank-order','multi-bank feed resolves status with correct destination profile');
// Real receiver is the second registered bank. The checkout showed PostBank.
$bankOrder['card']=$card;
$bankOrder['status']='expired';
$bankOrder['expires_at']=$at+1;
$bankOrders=[$bankOrder];
$bankState['payment_claims']=[];$bankCalls=0;
check(dsPayExecute($bankKey,$bankEvent,$now+3600,$bankRuntime)['result']==='confirmed'&&$bankCalls===1,'cross-bank renewal within grace');
check(dsPayExecute($bankKey,$manualBank,$now+3601,$bankRuntime)['result']==='already_confirmed'&&$bankCalls===1,'manual replay after cross-bank SMS cannot renew twice');
$bankOrder['type']='خرید';$bankOrder['subname']=$bankRow[1];$bankRow[9]='خرید';
$bankRows=[$bankRow];$bankOrders=[$bankOrder];$bankState['payment_claims']=[];$bankCalls=0;
check(dsPayExecute($bankKey,$manualBank,$now+3600,$bankRuntime)['result']==='confirmed'&&$bankCalls===1,'verified manual cross-bank purchase');
// V0.9: one four-field registration, authenticated acknowledgement and automatic eligibility.
$syncState=dsInitial();$syncKey=dsPair($syncState,$at-300);
dsPaySavePolicy($syncState,$account,$card,true,true,$at-200);
$syncState['payment_claims']=['historical'=>['order_id'=>'old']];
$legacySnapshot=dsPayPolicy($syncState);
$registration=['type'=>'bank_register','name'=>'Example bank','sender'=>'BANKTEST','account'=>$bankAccount,'card'=>$bankCard,'bank_id'=>''];
$before=$syncState;
check(dsAccept($syncState,str_repeat('0',64),$registration,$at-100)[0]===401&&$syncState===$before,'unpaired phone cannot register banks');
[$http,$ack]=dsAccept($syncState,$syncKey,$registration,$at-100);
check($http===200&&$ack['status']==='bank_registered'&&$ack['bank']['auto']&&$ack['bank']['manual'],'four fields register and activate without sample or secondary form');
$syncId=$ack['bank']['id'];
check(dsPayPolicy($syncState)===$legacySnapshot&&$syncState['payment_claims']===$before['payment_claims']&&$syncState['messages']===$before['messages'],'registration preserves old bank and payment history');
[$http,$again]=dsAccept($syncState,$syncKey,$registration,$at-90);
check($http===200&&$again['bank']['id']===$syncId&&$again['bank']['enabled_at']===$at-100&&count(dsPayRegisteredBanks($syncState))===2,'retry without bank id is idempotent and preserves activation time');
$registration['bank_id']=$syncId;$registration['name']='Renamed bank';
[$http,$edited]=dsAccept($syncState,$syncKey,$registration,$at-80);
check($http===200&&$edited['bank']['name']==='Renamed bank'&&$edited['bank']['enabled_at']===$at-100,'edit bank name without resetting payment window');
[$http,$list]=dsAccept($syncState,$syncKey,['type'=>'bank_list'],$at-79);
check($http===200&&$list['status']==='banks_list'&&count($list['banks'])===2,'paired phone downloads dashboard bank list');
$conflict=$registration;$conflict['card']='1111222233339998';
check(dsAccept($syncState,$syncKey,$conflict,$at-78)[0]===422&&dsPayProfiles($syncState)[$syncId]['card']===$bankCard,'conflicting destination cannot silently overwrite bank');
$malformed=$registration;$malformed['account']=['wrong'];
check(dsAccept($syncState,$syncKey,$malformed,$at-77)[0]===400,'malformed bank input rejected');
check(dsAccept($syncState,str_repeat('0',64),['type'=>'bank_list'],$at-76)[0]===401,'bank list requires authentication');
$labelled="شماره حساب مقصد: $bankAccount\nمبلغ واریز: 123,456 تومان\nتاریخ: 1405/09/26\nساعت: 10:37\nموجودی: 1,023,456 تومان";
$selected=dsPaySelectProfile(dsPayProfiles($syncState),$labelled,$bankSender);
check(isset($selected['notice'])&&$selected['notice']['amount']===1234560&&$selected['notice']['key']===$sel['notice']['key'],'explicit labelled rial/toman variants normalize to same transaction key');
check(dsPayNotice(str_replace(' تومان','',$labelled),$selected['policy'])===null,'labelled amount without currency is not guessed');
check(dsPayNotice($labelled."\n+1,234,560",$selected['policy'])===null,'conflicting amount lines cannot activate payment');
check(dsPayNotice(str_replace($bankAccount,'777777777777',$labelled),$selected['policy'])===null,'labelled notice must identify registered destination');
$syncOrders=[$bankOrder];$syncRows=[$bankRow];$syncCalls=0;
$syncRuntime=[
 'state'=>function(callable $fn,bool $write=true)use(&$syncState){return $fn($syncState);},
 'lock'=>fn(callable $fn)=>$fn(),
 'orders'=>function()use(&$syncOrders){return ['available'=>true,'orders'=>$syncOrders];},
 'grace'=>fn()=>86400,
 'rows'=>function()use(&$syncRows){return $syncRows;},
 'approve'=>function(string $id,array $meta)use(&$syncOrders,&$syncCalls,$now){
    $syncCalls++;
    foreach($syncOrders as &$item)if($item['id']===$id){$item['status']='paid';$item['paid_at']=$now;$item['matched_text']=$meta['text'];}unset($item);
    return ['ok'=>true];
 }
];
$labelEvent=$bankEvent;$labelEvent['body']=$labelled;
check(dsAccept($syncState,$syncKey,$labelEvent,$at+21)[0]===200,'newly synced sender accepted immediately');
$badEvent=$labelEvent;$badEvent['body']="واریز\nمبلغ: 1234560";
check(dsPayExecute($syncKey,$badEvent,$now,$syncRuntime)['result']==='bank_format_or_account'&&$syncCalls===0,'unknown format remains review and never executes');
check(dsPayExecute($syncKey,$labelEvent,$now,$syncRuntime)['result']==='confirmed'&&$syncCalls===1,'first compatible SMS from synced bank approves exact order');
check(dsPayExecute($syncKey,$bankEvent,$now,$syncRuntime)['result']==='already_confirmed'&&$syncCalls===1,'alternate format does not repeat the same payment');
dsPayPauseBank($syncState,$syncId,$now);
check(dsPayExecute($syncKey,$labelEvent,$now,$syncRuntime)['result']==='payment_disabled'&&$syncCalls===1,'dashboard stop still blocks financial execution');
$restarted=dsPayRegisterBank($syncState,'Example bank',$bankSender,$bankAccount,$bankCard,$now+60,$syncId);
check($restarted['auto']&&$restarted['enabled_at']===$now+60,'explicit save reactivates prospectively');
check(dsPayExecute($syncKey,$labelEvent,$now+60,$syncRuntime)['result']==='payment_outside_window'&&$syncCalls===1,'reactivation does not replay old notices');
$legacySync=dsPayRegisterBank($syncState,'Post Bank','POSTBANK',$account,$card,$now+60);
check($legacySync['id']==='postbank'&&$legacySync['enabled_at']===$legacySnapshot['enabled_at']&&count(dsPayRegisteredBanks($syncState))===2,'existing PostBank imports without duplicate profile or activation reset');
// Refah: synthetic account/card with the supplied bank format and example amounts.
$refState=dsInitial();$refAt=pnvParseJalaliDateTime('1405/09/26 16:23');$refNow=$refAt+300;
$refKey=dsPair($refState,$refAt-300);$refAccount='123456789';$refCard='1111222233334444';
$refBank=dsPayRegisterBank($refState,'بانک رفاه','REFAH',$refAccount,$refCard,$refAt-200);
$refBody="بانک رفاه\nحساب$refAccount\nکارت1,498,340+\nمانده238,415,545\n09/26-16:23";
$refNotice=dsPayNotice($refBody,$refBank,$refNow);
check(dsDeposit($refBody)&&dsAmount($refBody)===1498340&&$refNotice!==null&&$refNotice['amount']===1498340&&$refNotice['balance']===238415545&&$refNotice['date']==='1405/09/26'&&$refNotice['at']===$refAt&&$refNotice['latest_at']===$refAt+59,'Refah credit extracts amount, account, balance and Jalali date');
$largeRef="بانک رفاه\nحساب$refAccount\nکارت50,000,000+\nمانده223,955,607\n09/26-11:02";
check(dsAmount($largeRef)===50000000&&dsPayNotice($largeRef,$refBank,$refNow)['amount']===50000000,'Refah large credit sample');
$debit=str_replace('1,498,340+','1,498,340-',$refBody);
check(!dsDeposit($debit)&&dsAmount($debit)===null&&dsPayNotice($debit,$refBank,$refNow)===null,'Refah debit never classified as deposit');
check(!dsDeposit($refBody."\nرمز ورود 1234")&&!dsDeposit($refBody."\nکارت5,000+"),'Refah OTP or conflicting credit line rejected');
check(dsPayNotice(str_replace($refAccount,'987654321',$refBody),$refBank,$refNow)===null,'Refah foreign account rejected');
check(dsPayNotice($refBody,$refBank,$refAt-1)===null&&dsPayNotice($refBody,$refBank,$refAt+86401)===null,'Refah future or stale date rejected');
check(dsPayNotice($refBody,$refBank,null)===null,'yearless evidence requires reference timestamp');
check(dsPayNotice(str_replace('09/26','09/31',$refBody),$refBank,$refNow)===null,'invalid Jalali day rejected');
$boundary=pnvParseJalaliDateTime('1405/01/01 00:01');
$lastDate=pnvFormatJalaliDate($boundary-120);
$boundaryBody=str_replace('09/26-16:23',substr($lastDate,5).'-23:59',$refBody);
check(dsPayNotice($boundaryBody,$refBank,$boundary)['date']===$lastDate,'Refah Nowruz date resolves to previous Jalali year');
$canonical=dsPayNotice("واریز به حساب: $refAccount\n1,498,340+\n1405/09/26\n16:23\nمانده: 238,415,545 ریال",$refBank);
check($canonical['key']===$refNotice['key'],'Refah shares canonical identity with equivalent explicit-date credit');
$refEvent=['type'=>'sms','event_id'=>str_repeat('a',64),'sender'=>'REFAH','received_at'=>$refAt+20,'body'=>$refBody];
check(dsAccept($refState,$refKey,$refEvent,$refAt+21)[0]===200&&$refState['messages'][0]['amount']===1498340,'authenticated Refah sender accepted and amount displayed');
$badRef=$refEvent;$badRef['sender']='UNKNOWN';check(dsAccept($refState,$refKey,$badRef,$refAt+21)[0]===422,'unknown Refah sender rejected');
$badRef=$refEvent;$badRef['body']=$debit;$badRef['event_id']=str_repeat('b',64);check(dsAccept($refState,$refKey,$badRef,$refAt+21)[0]===422,'Refah debit rejected at inbox');
$refOrder=$o;$refOrder['id']='refah-order';$refOrder['code']=8340;$refOrder['amount']=1498340;$refOrder['card']=$refCard;$refOrder['created_at']=$refAt-60;$refOrder['expires_at']=$refAt+1800;
$refRow=$row;$refRow[3]='AUTO-8340';$refRow[8]=$refAt-60;$refRow[12]=1498340;$refRow[13]=8340;
$refOrders=[$refOrder];$refRows=[$refRow];$refCalls=0;
$refRuntime=[
 'state'=>function(callable $fn,bool $write=true)use(&$refState){return $fn($refState);},
 'lock'=>fn(callable $fn)=>$fn(),
 'orders'=>function()use(&$refOrders){return ['available'=>true,'orders'=>$refOrders];},
 'grace'=>fn()=>86400,
 'rows'=>function()use(&$refRows){return $refRows;},
 'approve'=>function(string $id,array $meta)use(&$refOrders,&$refCalls,&$refNow){
    $refCalls++;
    foreach($refOrders as &$item)if($item['id']===$id){$item['status']='paid';$item['paid_at']=$refNow;$item['matched_text']=$meta['text'];}unset($item);
    return ['ok'=>true];
 }
];
// Refah timestamps may lead the receiving device by a few seconds.
$savedState=$refState;
$early=$refEvent;
$early['received_at']=$refAt-4;
$refState['messages'][0]['received_at']=$refAt-4;
$refState['messages'][0]['saved_at']=$refAt-2;
$pending=dsPayExecute($refKey,$early,$refAt-2,$refRuntime);
check($pending['result']==='clock_pending' && $pending['due_at']===$refAt && $refCalls===0,'4s skew held until bank minute');
dsPayRecord($refState,$early['event_id'],$pending);
check(dsPayClockRun($refAt-1,$refRuntime)===[] && !$refCalls,'no early approval');
$held=$refState;
$refState=json_decode(json_encode($held),true);
check(dsPayClockRun($refAt,$refRuntime)===['confirmed'=>1] && $refCalls===1 && $refState['messages'][0]['execution']['result']==='confirmed','persistent queue approved at bank minute');
check(!dsPayClockRun($refAt+1,$refRuntime)&&$refCalls===1,'repeat worker is a no-op');
$refState=$held;
check(dsPayClockRun($refNow,$refRuntime)===['already_confirmed'=>1] && $refCalls===1,'prior confirmation cannot re-provision');
$refOrders=[$refOrder];$refCalls=0;
$refState=$held;
dsPair($refState,$refAt);
check(dsPayClockRun($refAt,$refRuntime)===['clock_review'=>1]&&!$refCalls,'device rotation blocks queued event');
$refState=$held;
$refState['bank_profiles'][$refBank['id']]['auto']=false;
check(dsPayClockRun($refAt,$refRuntime)===['clock_review'=>1]&&!$refCalls,'disabled bank blocks queued event');
$refState=$held;
$refOrders[0]['created_at']=$refAt-1;
check(dsPayClockRun($refAt,$refRuntime)===['clock_review'=>1]&&!$refCalls,'cannot pay order created during delay');
$refOrders=[$refOrder];$refState=$savedState;
foreach([120=>'clock_pending',121=>'clock_review'] as $lag=>$code){
    $edge=array_replace($early,['received_at'=>$refAt-$lag]);
    check(dsPayExecute($refKey,$edge,$refAt-1,$refRuntime)['result']===$code&&!$refCalls,'skew limit '.$lag);
}
foreach([['sender'=>'UNKNOWN'],['body'=>str_replace($refAccount,'987654321',$refBody)]] as $bad){
    check(dsPayExecute($refKey,array_replace($early,$bad),$refAt-1,$refRuntime)['result']==='bank_format_or_account'&&!$refCalls,'skew does not bypass sender or account');
}
check(dsPayExecute($refKey,$early,$refAt+1,$refRuntime)['result']==='confirmed'&&$refCalls===1,'delayed transport processed immediately when due');
$refOrders=[$refOrder];$refState=$savedState;$refCalls=0;
check(dsPayExecute($refKey,$refEvent,$refNow,$refRuntime)['result']==='confirmed'&&$refCalls===1,'Refah exact order approved once via existing engine');
$refManual=['type'=>'manual_verified','bank_verified'=>true,'event_id'=>str_repeat('c',64),'body'=>$refBody];
check(dsPayExecute($refKey,$refManual,$refNow,$refRuntime)['result']==='already_confirmed'&&$refCalls===1,'manual and automatic Refah notices deduplicate');
$nextYear=pnvParseJalaliDateTime('1406/09/26 16:28');
$nextNotice=dsPayNotice($refBody,$refBank,$nextYear);
check($nextNotice['key']!==$refNotice['key']&&$nextNotice['refah_fingerprint']===$refNotice['refah_fingerprint'],'yearless replay identity persists across years');
$nextOrder=$refOrder;$nextOrder['id']='next-year-order';$nextOrder['created_at']=$nextNotice['at']-60;$nextOrder['expires_at']=$nextNotice['at']+1800;
check(dsPayDecision([$refOrders[0],$nextOrder],$refBank,$nextNotice,$nextYear,86400)['result']==='ambiguous_payment','identical historical Refah notice cannot approve next-year order');
$refOrders=[$nextOrder];$refRows[0][8]=$nextOrder['created_at'];
check(dsPayExecute($refKey,$refManual,$nextYear,$refRuntime)['result']==='previous_attempt'&&$refCalls===1,'durable claim prevents replay even after order history removal');
$polAt=pnvParseJalaliDateTime('1405/10/05 18:32');
$polBody="بانک رفاه\nحساب$refAccount\nپل1,498,120+\nمانده1,923,033\n10/05-18:32";
$pol=dsPayNotice($polBody,$refBank,$polAt+20);
check(dsAmount($polBody)===1498120 && $pol['amount']===1498120 && $pol['balance']===1923033 && $pol['at']===$polAt,'POL credit and separate balance');
check(dsAmount(str_replace('پل1,498,120','پل: ۱٬۴۹۸٬۱۲۰',$polBody))===1498120,'POL Persian digits');
check(!dsDeposit(str_replace('+','-',$polBody))&&!dsDeposit($polBody."\nکارت2,000+")&&!dsDeposit(str_replace('پل','پلک',$polBody)),'reject debit, conflicting or unknown POL lines');
check(!dsPayNotice($polBody,$refBank,$polAt+86401)&&!dsPayNotice(str_replace($refAccount,'987654321',$polBody),$refBank,$polAt+20),'POL time and account enforced');
$refNow=$polAt+20;
$refOrders=[array_replace($refOrder,['id'=>'pol-order','amount'=>1498120,'code'=>8120,'created_at'=>$polAt-60,'expires_at'=>$polAt+1800])];
$refRows=[array_replace($refRow,[3=>'AUTO-8120',8=>$polAt-60,12=>1498120,13=>8120])];
$refCalls=0;
$polEvent=array_replace($refEvent,['event_id'=>str_repeat('8',64),'body'=>$polBody,'received_at'=>$refNow]);
check(dsAccept($refState,$refKey,$polEvent,$refNow)[0]===200,'POL accepted at inbox');
check(dsPayExecute($refKey,$polEvent,$refNow,$refRuntime)['result']==='confirmed'&&$refCalls===1,'POL approved once');
$polManual=array_replace($refManual,['body'=>$polBody,'event_id'=>str_repeat('7',64)]);
check(dsPayExecute($refKey,$polManual,$refNow,$refRuntime)['result']==='already_confirmed'&&$refCalls===1,'POL replay not credited twice');
echo "ALL DIRECT PAYMENT TESTS PASSED\n";
