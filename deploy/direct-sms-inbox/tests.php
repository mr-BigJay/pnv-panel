<?php
declare(strict_types=1);
require __DIR__.'/inbox.php';
function expect(bool $ok,string $label): void{if(!$ok)throw new RuntimeException('FAIL '.$label);echo "OK $label\n";}
$now=1800000000;$s=dsInitial();$key=dsPair($s,$now-60);
$p=['type'=>'sms','event_id'=>str_repeat('a',64),'sender'=>'POSTBANK','received_at'=>$now-10,'body'=>"پست بانک\nواريز به کارت: 6156\n+998,190\n1405/05/10\n9:47\nمانده: 44,108,899 ريال"];
expect(strlen($key)===64&&dsAuth($s,$key)&&!str_contains(json_encode($s),$key),'private pairing');
expect(dsAccept($s,str_repeat('f',64),$p,$now)[0]===401&&count($s['messages'])===0,'wrong key rejected');
expect(dsAccept($s,$key,['type'=>'test'],$now)[1]['status']==='test_ok'&&count($s['messages'])===0,'nonfinancial test');
expect(dsAccept($s,$key,['type'=>'heartbeat'],$now)[1]['status']==='online'&&count($s['messages'])===0,'heartbeat');
dsAccept($s,$key,['type'=>'heartbeat','health'=>['pending'=>2,'version'=>'0.9.3-direct','body'=>'ignored','recovery'=>true]],$now);
expect($s['health']['pending']===2&&$s['health']['recovery']&&!isset($s['health']['body'])&&!$s['messages'],'health uses allowlisted counters only');
expect(dsAccept($s,$key,$p,$now)[1]['status']==='received'&&$s['messages'][0]['amount']===998190,'sample deposit and ignore balance');
expect(dsAccept($s,$key,$p,$now)[1]['status']==='duplicate'&&count($s['messages'])===1,'retry same event id');
$q=$p;$q['event_id']=str_repeat('b',64);
expect(dsAccept($s,$key,$q,$now)[1]['status']==='duplicate','same text and time different event');
$q=$p;$q['body'].="\nتوضیح";
expect(dsAccept($s,$key,$q,$now)[0]===409,'id collision');
$q=$p;$q['event_id']=str_repeat('c',64);$q['received_at']++;
expect(dsAccept($s,$key,$q,$now)[1]['status']==='received'&&count($s['messages'])===2,'distinct same amount messages kept');
$q=$p;$q['event_id']=str_repeat('d',64);$q['sender']='UNKNOWN';
expect(dsAccept($s,$key,$q,$now)[0]===422,'sender restriction');
$q=$p;$q['event_id']=str_repeat('e',64);$q['body']='واریز رمز ورود 123456';
expect(dsAccept($s,$key,$q,$now)[0]===422,'OTP rejected');
$q['body']='برداشت واریز +998,190';
expect(dsAccept($s,$key,$q,$now)[0]===422,'withdrawal rejected');
$q=$p;$q['event_id']=str_repeat('f',64);$q['received_at']=$now-61;
expect(dsAccept($s,$key,$q,$now)[0]===422,'historical deposit rejected');
expect(dsAmount("واریز ۲۵۰٬۰۰۰ تومان\nمانده ۹۰۰٬۰۰۰ تومان")===2500000,'normalize explicit toman');
expect(dsAmount("واریز به کارت: 6156\nمانده: 2,500,000 ریال")===null,'no false amount from card or balance');
expect(dsAmount("واریز +100,000\n+200,000")===null,'ambiguous amount');
$new=dsPair($s,$now);
expect(!dsAuth($s,$key)&&dsAuth($s,$new)&&count($s['messages'])===2,'rotate key keeps inbox');
$dir=sys_get_temp_dir().'/pnv-sms-test-'.bin2hex(random_bytes(6));mkdir($dir,0700);
try{
 file_put_contents($dir.'/state.json',json_encode(dsInitial()));
 $k=dsState(fn(array &$x)=>dsPair($x,$now-60),true,$dir);
 dsState(fn(array &$x)=>dsAccept($x,$k,$p,$now),true,$dir);
 $snap=dsState(fn(array &$x)=>$x,false,$dir);
 expect(count($snap['messages'])===1&&dsAuth($snap,$k)&&(fileperms($dir.'/state.json')&0777)===0600,'atomic private persisted state');
 file_put_contents($dir.'/state.json','broken');
 try{dsState(fn(array &$x)=>$x,false,$dir);throw new LogicException('not rejected');}catch(RuntimeException $e){expect($e->getMessage()==='storage_corrupt','corrupt state fails closed');}
}finally{foreach(glob($dir.'/*') as $f)unlink($f);rmdir($dir);}
echo "ALL DIRECT SMS TESTS PASSED\n";


$now=1800000000;$s=dsInitial();$key=dsPair($s,$now-60);
$body="پست بانک\nواریز به کارت: 6156\n+998,190\n1405/05/10\n9:47";
$sms=['type'=>'sms','event_id'=>str_repeat('1',64),'sender'=>'POSTBANK','received_at'=>$now-10,'body'=>$body];
expect(dsAccept($s,$key,$sms,$now)[1]['status']==='received','conversation automatic message');
$manual=['type'=>'manual','event_id'=>str_repeat('2',64),'body'=>"واریز +2,000,000"];
expect(dsAccept($s,$key,$manual,$now+1)[1]['status']==='received'&&$s['messages'][1]['source']==='manual'&&$s['last_sms']===$now,'manual message explicitly distinguished');
expect(dsAccept($s,$key,$manual,$now+2)[1]['status']==='duplicate'&&count($s['messages'])===2,'manual retry idempotent across times');
$q=$manual;$q['event_id']=str_repeat('3',64);$q['body']='واریز رمز 1234';
expect(dsAccept($s,$key,$q,$now+2)[0]===422,'manual OTP rejected');
$q=['type'=>'feed','view'=>'messages','page'=>1];
expect(dsAccept($s,str_repeat('f',64),$q,$now)[0]===401,'feed requires authentication');
$paid=['id'=>'order1','user'=>'sample','type'=>'تمدید','plan'=>'20 GB','code'=>1234,'amount'=>998190,'currency'=>'rial','status'=>'paid','created_at'=>$now-30,'payment_received_at'=>$now-9,'paid_at'=>$now-8,'matched_text'=>$body,'link'=>'secret-link','card'=>'secret-card'];
$pending=$paid;$pending['id']='order2';$pending['status']='waiting';$pending['paid_at']=0;$pending['matched_text']='';
$other=$paid;$other['id']='order3';$other['amount']=2000000;$other['matched_text']='different text';$other['paid_at']=$now;
$old=$paid;$old['id']='old';$old['paid_at']=$now-120;$old['created_at']=$now-200;$old['matched_text']='old transaction';
$orders=['available'=>true,'orders'=>[$paid,$pending,$other,$old]];
$r=dsBuildFeed(dsAccept($s,$key,$q,$now+2)[1],$orders,$now+2);
expect($r['items'][0]['result']==='candidate'&&$r['items'][0]['order']===null,'same amount alone never confirmed');
expect($r['items'][1]['result']==='confirmed'&&$r['items'][1]['order']['id']==='order1','exact evidence and real paid status');
$q['view']='confirmed';$r=dsBuildFeed(dsAccept($s,$key,$q,$now+2)[1],$orders,$now+2);
expect($r['total']===2&&count($r['items'])===2,'confirmed feed only paid since pairing');
$j=json_encode($r);expect(!str_contains($j,'secret-link')&&!str_contains($j,'secret-card'),'confirmed report excludes subscription secrets');
$q['view']='messages';$r=dsBuildFeed(dsAccept($s,$key,$q,$now+2)[1],['available'=>false,'orders'=>[]],$now+2);
expect(!$r['orders_available']&&$r['items'][0]['result']==='orders_unavailable','unavailable orders never confirmed');
$duplicate=$s['messages'][0];$duplicate['id']='duplicate';$r=dsMessageReport($s['messages'][0],[$paid],[$s['messages'][0],$duplicate],true);
expect($r['result']==='ambiguous'&&$r['order']===null,'duplicate text prevents attribution');
$failed=$paid;$failed['status']='payment_received_provision_failed';$failed['paid_at']=0;
$r=dsMessageReport($s['messages'][0],[$failed],$s['messages'],true);
expect($r['result']==='provision_failed','provision failure not green');
$originalSince=$s['report_since'];$new=dsPair($s,$now+10);
expect($s['report_since']===$originalSince&&!dsAuth($s,$key)&&dsAuth($s,$new),'report scope survives key rotation');
echo "ALL DIRECT CONVERSATION TESTS PASSED\n";
