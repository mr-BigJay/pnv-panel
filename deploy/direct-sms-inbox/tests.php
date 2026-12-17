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
