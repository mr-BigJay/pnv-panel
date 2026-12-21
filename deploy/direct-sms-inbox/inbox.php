<?php
declare(strict_types=1);
// Direct SMS inbox; opt-in payment execution lives in the separate adapter.
const PNV_SMS_DIR = '/var/lib/pnv-direct-sms';
function dsInitial(): array {return ['device'=>null,'last_contact'=>0,'last_test'=>0,'last_sms'=>0,'rate_minute'=>0,'rate_count'=>0,'messages'=>[],'seen'=>[]];}
function dsState(callable $fn, bool $write=true, string $dir=PNV_SMS_DIR): mixed {
    $lock=fopen($dir.'/state.lock','c');
    if(!$lock)throw new RuntimeException('storage_unavailable');
    @chmod($dir.'/state.lock',0600);
    try{
        if(!flock($lock,$write?LOCK_EX:LOCK_SH))throw new RuntimeException('lock_failed');
        $path=$dir.'/state.json';
        $raw=file_get_contents($path);
        $s=json_decode($raw===false?'':$raw,true);
        if(!is_array($s)||!is_array($s['messages']??null)||!is_array($s['seen']??null))throw new RuntimeException('storage_corrupt');
        $before=$s;
        $result=$fn($s);
        if($write&&$before!==$s){
            $tmp=tempnam($dir,'.sms-');
            if($tmp===false)throw new RuntimeException('storage_unavailable');
            try{
                if(dirname($tmp)!==$dir||!chmod($tmp,0600))throw new RuntimeException('storage_unavailable');
                $json=json_encode($s,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
                if(file_put_contents($tmp,$json)!==strlen($json)||!rename($tmp,$path))throw new RuntimeException('storage_write_failed');
            }finally{if(is_file($tmp))unlink($tmp);}
        }
        return $result;
    }finally{flock($lock,LOCK_UN);fclose($lock);}
}
function dsPair(array &$s,int $now): string{
    unset($s['health']);
    $key=bin2hex(random_bytes(32));
    $s['report_since']=(int)($s['report_since']??$s['device']['issued_at']??$now);
    $s['device']=['hash'=>hash('sha256',$key),'issued_at'=>$now];
    foreach(['last_contact','last_test','last_sms','rate_minute','rate_count'] as $k)$s[$k]=0;
    return $key;
}
function dsAuth(array $s,string $key): bool {
    return preg_match('/^[a-f0-9]{64}$/D',$key)===1&&is_string($s['device']['hash']??null)&&hash_equals($s['device']['hash'],hash('sha256',$key));
}
function dsNormalize(string $s): string{
    return strtr($s,['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9','ي'=>'ی','ى'=>'ی','ك'=>'ک','٬'=>',',"\u{200c}"=>' ']);
}
function dsSender(string $s): string{
    $s=strtolower(preg_replace('/[\s\p{Cf}\p{Z}()-]/u','',dsNormalize($s))??'');
    if(preg_match('/^(?:\+98|0098)9[0-9]{9}$/D',$s))$s='0'.substr($s,-10);
    return $s;
}
function dsAllowedBankSender(array $s,string $sender): bool{
    if($sender===($s['legacy_bank_identity']['sender']??'postbank'))return true;
    if($sender==='')return false;
    foreach($s['bank_profiles']??[] as $p)if(is_array($p)&&($p['sender']??null)===$sender)return true;
    return false;
}
// Refah SMS: exact five-line credit format; the card line is an amount, not a card number.
function dsRefahText(string $s): string{
    return trim(str_replace(["\r\n","\r"],"\n",preg_replace('/\p{Cf}/u','',dsNormalize($s))??''));
}
function dsRefahHeader(string $s): bool{
    return preg_match('/\Aبانک[ \t]+رفاه[ \t]*(?:\n|$)/u',dsRefahText($s))===1;
}
function dsRefahFields(string $s): ?array{
    $num='(?:[0-9]{1,3}(?:,[0-9]{3})+|[0-9]{1,12})';
    $pattern='/\Aبانک[ \t]+رفاه[ \t]*\n[ \t]*حساب[ \t]*[:：]?[ \t]*([0-9]{6,24})[ \t]*\n[ \t]*کارت[ \t]*[:：]?[ \t]*('.$num.')[ \t]*\+[ \t]*\n[ \t]*مانده[ \t]*[:：]?[ \t]*('.$num.')[ \t]*\n[ \t]*([0-9]{1,2})\/([0-9]{1,2})[ \t]*-[ \t]*([0-9]{1,2}):([0-9]{2})[ \t]*\z/u';
    if(!preg_match($pattern,dsRefahText($s),$m))return null;
    $amount=(int)str_replace(',','',$m[2]);$balance=(int)str_replace(',','',$m[3]);
    $month=(int)$m[4];$day=(int)$m[5];$hour=(int)$m[6];$minute=(int)$m[7];
    if($amount<1000||$amount>999999999999||$balance>999999999999||$month<1||$month>12||$day<1||$day>($month<=6?31:30)||$hour>23||$minute>59)return null;
    return ['account'=>$m[1],'amount'=>$amount,'balance'=>$balance,'month'=>$month,'day'=>$day,'hour'=>$hour,'minute'=>$minute];
}
function dsDeposit(string $s): bool {
    $s=dsNormalize($s);
    if(preg_match('/رمز|کد\s*(?:ورود|تایید|تأیید)|otp|verification|برداشت|خرید\s*از|پرداخت\s*به/iu',$s))return false;
    if(dsRefahHeader($s))return dsRefahFields($s)!==null;
    return preg_match('/واریز|بستانکار/u',$s)===1;
}
function dsAmount(string $body): ?int {
    if(dsRefahHeader($body))return dsRefahFields($body)['amount']??null;
    // Deliberately conservative; do not infer a unit or use balance/date/card digits.
    $s=dsNormalize($body);
    $s=preg_replace('/^\s*(?:مانده|موجودی)\s*[:：]?.*$/mu','',$s)??'';
    $values=[];
    if(preg_match_all('/(?:\+\h*|(?:مبلغ\s*(?:واریز)?|واریز)\s*[:：]?\s*)(\d{1,3}(?:,\d{3})+|\d{4,12})(?![\d,\/])\h*(ریال|تومان)?/u',$s,$m,PREG_SET_ORDER)){
        foreach($m as $row){
            $n=(int)str_replace(',','',$row[1]);$unit=$row[2]??'';
            if($unit==='تومان')$n*=10;
            // A leading plus is the established PostBank rial format; plain number needs explicit unit.
            if($unit===''&&!str_starts_with(ltrim($row[0]),'+'))continue;
            if($n>=1000&&$n<=999999999999)$values[$n]=true;
        }
    }
    if(preg_match_all('/^[ \t]*(\d{1,3}(?:,\d{3})+|\d{4,12})[ \t]*\+[ \t]*(?:ریال)?[ \t]*$/mu',$s,$suffix)){
        foreach($suffix[1] as $v){$n=(int)str_replace(',','',$v);if($n>=1000&&$n<=999999999999)$values[$n]=true;}
    }
    return count($values)===1?(int)array_key_first($values):null;
}
function dsReply(int $http,array $v): array{return [$http,$v];}
// Diagnostic metadata is never used for matching, deduplication or authorization.
function dsDeliveryTiming(array $p,int $now): array{
    $d=$p['delivery']??null;
    if(!is_array($d)||!in_array($d['via']??null,['broadcast','inbox'],true))return [];
    $safe=['via'=>$d['via']];
    foreach(['received_ms','queued_ms','first_try_ms'] as $name){
        $v=$d[$name]??null;
        if(!is_int($v)||$v<($now-172800)*1000||$v>($now+300)*1000)return [];
        $safe[$name]=$v;
    }
    if($safe['queued_ms']<$safe['received_ms']||$safe['first_try_ms']<$safe['queued_ms'])return [];
    if(is_int($d['attempts']??null))$safe['attempts']=max(1,min(100000,$d['attempts']));
    return $safe;
}

// Only the order ID for the exact originating event is needed for display.
function dsFeedMessages(array $s): array{
    $origin=[];
    foreach($s['payment_claims']??[] as $claim){
        $id=$claim['event_id']??'';
        if($id!=='')$origin[$id]=array_key_exists($id,$origin)?null:($claim['order_id']??null);
    }
    $messages=$s['messages'];
    foreach($messages as &$m){
        unset($m['origin_order']);
        if(isset($origin[$m['id']??'']))$m['origin_order']=$origin[$m['id']];
    }
    return $messages;
}

function dsAccept(array &$s,string $key,array $p,int $now): array{
    if(!dsAuth($s,$key))return dsReply(401,['ok'=>false,'error'=>'unauthorized']);
    $minute=intdiv($now,60);
    if($s['rate_minute']!==$minute){$s['rate_minute']=$minute;$s['rate_count']=0;}
    if(++$s['rate_count']>120)return dsReply(429,['ok'=>false,'error'=>'rate_limit']);
    $s['messages']=array_values(array_filter($s['messages'],fn($m)=>(int)$m['saved_at']>=$now-30*86400));
    $s['seen']=array_filter($s['seen'],fn($m)=>(int)$m['saved_at']>=$now-30*86400);
    $type=$p['type']??'';
    if($type==='test'||$type==='heartbeat'){
        $s['last_contact']=$now;
        if($type==='test')$s['last_test']=$now;
        if($type==='heartbeat' && is_array($p['health']??null)){
            $h=$p['health'];
            $safe=['at'=>$now];
            foreach(['pending','rejected','oldest','last_sent','last_scan'] as $field){
                $safe[$field]=is_int($h[$field]??null)?max(0,min($now,$h[$field])):0;
            }
            $safe['battery']=is_int($h['battery']??null)?max(-1,min(100,$h['battery'])):-1;
            $safe['version']=is_string($h['version']??null)&&preg_match('/^[0-9a-zA-Z.-]{1,32}$/D',$h['version'])?$h['version']:'?';
            foreach(['recovery','auto'] as $field)$safe[$field]=($h[$field]??false)===true;
            $s['health']=$safe;
        }
        return dsReply(200,['ok'=>true,'status'=>$type==='test'?'test_ok':'online','server_time'=>$now,'mode'=>'review_only']);
    }
    if(in_array($type,['bank_register','bank_list'],true)){
        if(!function_exists('dsPayRegisterBank'))return dsReply(503,['ok'=>false,'error'=>'bank_sync_unavailable']);
        $s['last_contact']=$now;
        if($type==='bank_list')return dsReply(200,['ok'=>true,'status'=>'banks_list','mode'=>'review_only','banks'=>dsPayRegisteredBanks($s)]);
        foreach(['name','sender','account','card'] as $field)if(!is_string($p[$field]??null))return dsReply(400,['ok'=>false,'error'=>'invalid_bank_profile']);
        if(isset($p['bank_id'])&&!is_string($p['bank_id']))return dsReply(400,['ok'=>false,'error'=>'invalid_bank_profile']);
        try{
            $bank=dsPayRegisterBank($s,$p['name'],$p['sender'],$p['account'],$p['card'],$now,$p['bank_id']??'');
            return dsReply(200,['ok'=>true,'status'=>'bank_registered','mode'=>'review_only','bank'=>$bank]);
        }catch(InvalidArgumentException $e){return dsReply(422,['ok'=>false,'error'=>$e->getMessage()]);}
    }
    if($type==='feed'){
        $view=$p['view']??'messages';$page=$p['page']??1;
        if(!in_array($view,['messages','confirmed'],true)||!is_int($page)||$page<1||$page>100)return dsReply(400,['ok'=>false,'error'=>'invalid_feed']);
        $s['last_contact']=$now;
        return dsReply(200,['ok'=>true,'status'=>'feed','mode'=>'review_only','view'=>$view,'page'=>$page,'since'=>(int)($s['report_since']??$s['device']['issued_at']),'inbox'=>dsFeedMessages($s)]);
    }
    $verified=$type==='manual_verified'&&($p['bank_verified']??false)===true;
    $manual=$type==='manual'||$verified;
    if((!$manual&&$type!=='sms')||!is_string($p['event_id']??null)||preg_match('/^[a-f0-9]{64}$/D',$p['event_id'])!==1||(!$manual&&(!is_int($p['received_at']??null)||!is_string($p['sender']??null)))||!is_string($p['body']??null))return dsReply(400,['ok'=>false,'error'=>'invalid_payload']);
    $sender=$manual?'manual':dsSender($p['sender']);$body=trim($p['body']);$at=$manual?$now:$p['received_at'];$id=$p['event_id'];
    if((!$manual&&!dsAllowedBankSender($s,$sender))||$body===''||strlen($body)>6000||preg_match('//u',$body)!==1||!dsDeposit($body))return dsReply(422,['ok'=>false,'error'=>'rejected_non_deposit']);
    $finger=hash('sha256',$manual?($verified?"manual_verified\n":"manual\n").$body:$sender."\n".$at."\n".$body);
    if(isset($s['seen'][$id])){
        if(!hash_equals($s['seen'][$id]['finger'],$finger))return dsReply(409,['ok'=>false,'error'=>'event_conflict']);
        $s['last_contact']=$now;return dsReply(200,['ok'=>true,'status'=>'duplicate','event_id'=>$id,'mode'=>'review_only']);
    }
    if($at<(int)$s['device']['issued_at']||$at<$now-86400||$at>$now+300)return dsReply(422,['ok'=>false,'error'=>'outside_new_message_window']);
    foreach($s['seen'] as $old){
        if(hash_equals($old['finger'],$finger)){
            $s['last_contact']=$now;
            return dsReply(200,['ok'=>true,'status'=>'duplicate','event_id'=>$id,'mode'=>'review_only']);
        }
    }
    // Keep a bounded, private inbox and a longer duplicate history; no money movement in this module.

    if(count($s['seen'])>=20000)return dsReply(503,['ok'=>false,'error'=>'inbox_capacity']);
    $s['seen'][$id]=['finger'=>$finger,'saved_at'=>$now];
    $s['messages'][]=['id'=>$id,'sender'=>$manual?'MANUAL':strtoupper($sender),'source'=>$manual?'manual':'sms','verified_manual'=>$verified,'received_at'=>$at,'saved_at'=>$now,'body'=>$body,'amount'=>dsAmount($body)];
    if(!$manual&&($timing=dsDeliveryTiming($p,$now)))$s['messages'][array_key_last($s['messages'])]['delivery']=$timing;
    $s['messages']=array_slice($s['messages'],-1000);
    $s['last_contact']=$now;if(!$manual)$s['last_sms']=$now;
    return dsReply(200,['ok'=>true,'status'=>'received','event_id'=>$id,'mode'=>'review_only']);
}

// Read-only reporting. No calls to approval, expiration, or provisioning functions.
function dsOrderSnapshot(?string $path=null): array {
    $override=getenv('PNV_INSTANT_PAYMENTS_PATH');
    $path=$path??(is_string($override)&&trim($override)!==''?trim($override):'/var/www/html/db/instant_payments.json');
    if(!is_file($path))return ['available'=>false,'orders'=>[]];
    $f=@fopen($path,'rb');if(!$f)return ['available'=>false,'orders'=>[]];
    try{
        if(!flock($f,LOCK_SH))return ['available'=>false,'orders'=>[]];
        $raw=stream_get_contents($f,33554433);
        if($raw===false||strlen($raw)>33554432)return ['available'=>false,'orders'=>[]];
        $o=json_decode($raw,true);
        return is_array($o)&&array_is_list($o)?['available'=>true,'orders'=>$o]:['available'=>false,'orders'=>[]];
    }finally{flock($f,LOCK_UN);fclose($f);}
}
function dsOrderAmount(array $o): int{
    $n=(int)($o['amount']??0);
    if(strtolower(trim((string)($o['currency']??'rial')))!=='rial'&&$n>0&&$n<1000000)$n*=10;
    return $n;
}
function dsOrderReport(array $o): array{
    $received=(int)($o['payment_received_at']??0);
    $paid=(int)($o['paid_at']??0);
    return ['processing_s'=>$received>0&&$paid>=$received?$paid-$received:null,'id'=>(string)($o['id']??''),'user'=>(string)($o['user']??''),'type'=>(string)($o['type']??''),'plan'=>(string)($o['plan']??''),'tracking'=>'AUTO-'.str_pad((string)(int)($o['code']??0),4,'0',STR_PAD_LEFT),'amount'=>dsOrderAmount($o),'paid_at'=>(int)($o['paid_at']??0),'status'=>(string)($o['status']??''),'renew_outcome'=>(string)($o['renew_outcome']??'')];
}
function dsEvidenceText(string $s): string{
    return trim(preg_replace('/\s+/u',' ',dsNormalize($s))??'');
}
function dsMessageReport(array $m,array $orders,array $inbox,bool $available): array{
    $m['source']=$m['source']??'sms';
    $m['result']=$available?'review':'orders_unavailable';
    $m['order']=null;
    $exec=$m['execution']??null;
    if(is_array($exec)&&!empty($exec['result'])){
        $m['result']=$exec['result'];
        $id=(string)($exec['order']['id']??'');
        if($id!==''&&$available){
            foreach($orders as $o)if(is_array($o)&&($o['id']??'')===$id){
                $m['order']=dsOrderReport($o);
                // Only trust subsequent order status if the exact bank transaction was attributed.
                if(in_array($exec['result'],['confirmed','already_confirmed','processing','previously_received','provision_failed'],true)){
                    $raw=(string)($o['matched_text']??'');
                    if($raw!==''&&dsEvidenceText($raw)===dsEvidenceText((string)$m['body'])){
                        // Historical retries are display-only. Exact message, paid order and
                        // originating claim are all required, including beyond the 24h window.
                        $original=($m['origin_order']??null)===$id&&!isset($exec['confirmation_basis']);
                        $m['result']=match($o['status']??''){
                            'paid'=>(int)($o['paid_at']??0)>0?($exec['result']==='already_confirmed'&&!$original?'already_confirmed':'confirmed'):'previous_attempt',
                            'payment_received_provision_failed'=>'provision_failed',
                            'processing','payment_received'=>'processing',
                            default=>'previous_attempt'
                        };
                    }elseif(in_array($exec['result'],['confirmed','already_confirmed','processing','previously_received','provision_failed'],true)){
                        // Cross-format bank evidence was checked by the adapter, but a stale paid snapshot is not enough.
                        if(($o['status']??'')==='paid'&&(int)($o['paid_at']??0)>0&&in_array($exec['result'],['confirmed','already_confirmed'],true))$m['result']=$exec['result'];
                        else $m['result']='previous_attempt';
                    }
                }
                return $m;
            }
        }
        if($id!==''&&!$available)$m['result']='orders_unavailable';
        elseif($id!==''&&$m['order']===null)$m['result']='previous_attempt';
        return $m;
    }
    if(!$available||$m['amount']===null)return $m;
    // A same-amount order alone cannot prove that a particular SMS paid that order.
    $e=dsEvidenceText((string)$m['body']);
    $copies=0;
    foreach($inbox as $other)if(dsEvidenceText((string)$other['body'])===$e)$copies++;
    $exact=[];$candidates=0;
    foreach($orders as $o){
        if(!is_array($o)||empty($o['id'])||dsOrderAmount($o)!==(int)$m['amount'])continue;
        $created=(int)($o['created_at']??0);
        if($created<=0||$created>$m['received_at']||$m['received_at']-$created>86400)continue;
        if(!in_array($o['status']??'',['waiting','expired','paid','payment_received','processing','payment_received_provision_failed'],true))continue;
        $candidates++;
        $raw=(string)($o['matched_text']??'');
        $paid=(int)($o['paid_at']??0);$received=(int)($o['payment_received_at']??0);
        if($raw!==''&&strlen($raw)<500&&strlen((string)$m['body'])<500&&$e!==''&&dsEvidenceText($raw)===$e&&($received>0||$paid>0)&&abs(($received?:$paid)-(int)$m['received_at'])<=86400)$exact[]=$o;
    }
    $m['candidate_count']=$candidates;
    if(count($exact)===1&&$copies===1){
        $o=$exact[0];
        $m['order']=dsOrderReport($o);
        $m['result']=match($o['status']){
            'paid'=>((int)($o['paid_at']??0)>0?'confirmed':'review'),
            'payment_received_provision_failed'=>'provision_failed',
            'payment_received','processing'=>'processing',
            default=>'review'
        };
    }elseif($candidates>1||count($exact)>1||$copies>1)$m['result']='ambiguous';
    elseif($candidates===1)$m['result']='candidate';
    else $m['result']='unmatched';
    return $m;
}
function dsBuildFeed(array $data,array $snapshot,int $now): array{
    $inbox=$data['inbox'];unset($data['inbox']);
    $since=max((int)$data['since'],$now-30*86400);unset($data['since']);
    $orders=$snapshot['orders'];$available=$snapshot['available'];
    $data['orders_available']=$available;$data['server_time']=$now;
    $page=$data['page'];$size=10;
    if($data['view']==='confirmed'){
        $items=[];
        if($available)foreach($orders as $o){
            if(!is_array($o)||empty($o['id'])||($o['status']??'')!=='paid')continue;
            $at=(int)($o['paid_at']??0);
            if($at<$since||$at>$now+60)continue;
            $items[]=dsOrderReport($o);
        }
        usort($items,fn($a,$b)=>$b['paid_at']<=>$a['paid_at']);
        $data['total']=count($items);$data['items']=array_slice($items,($page-1)*$size,$size);
    }else{
        $inbox=array_values(array_filter($inbox,fn($m)=>(int)$m['saved_at']>=$now-30*86400));
        $items=array_reverse($inbox);
        $data['total']=count($items);
        $data['items']=array_map(fn($m)=>dsMessageReport($m,$orders,$inbox,$available),array_slice($items,($page-1)*$size,$size));
    }
    $data['has_more']=$page*$size<$data['total'];return $data;
}
