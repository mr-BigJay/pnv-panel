<?php
declare(strict_types=1);
// Only the direct relay calls this adapter. Existing purchase/renewal engine is unchanged.
function dsPayPolicy(array $s): array{
    $p=$s['payment_policy']??[];
    return ['account'=>(string)($p['account']??''),'card'=>(string)($p['card']??''),'manual'=>!empty($p['manual']),'auto'=>!empty($p['auto']),'enabled_at'=>(int)($p['enabled_at']??0)];
}
function dsPaySavePolicy(array &$s,string $account,string $card,bool $manual,bool $auto,int $now): void{
    $account=preg_replace('/[\s-]/u','',dsNormalize($account))??'';
    $card=preg_replace('/[\s-]/u','',dsNormalize($card))??'';
    if(($account!==''&&!preg_match('/^\d{6,24}$/D',$account))||($card!==''&&!preg_match('/^\d{16}$/D',$card))||(($manual||$auto)&&($account===''||$card==='')))throw new InvalidArgumentException('invalid_bank_mapping');
    foreach($s['bank_profiles']??[] as $bank){
        if(($account!==''&&$account===($bank['account']??''))||($card!==''&&$card===($bank['card']??'')))throw new InvalidArgumentException('duplicate_bank_destination');
    }
    $old=dsPayPolicy($s);
    $p=['account'=>$account,'card'=>$card,'manual'=>$manual,'auto'=>$auto,'enabled_at'=>$now];
    if($old['account']===$account&&$old['card']===$card&&$old['manual']===$manual&&$old['auto']===$auto)$p['enabled_at']=$old['enabled_at'];
    $s['payment_policy']=$p;
}
// The original PostBank profile stays unchanged, including its canonical dedup key.
function dsPayProfiles(array $s): array{
    $legacy=dsPayPolicy($s);
    $identity=$s['legacy_bank_identity']??[];
    $profiles=['postbank'=>array_merge($legacy,['id'=>'postbank','name'=>(string)($identity['name']??'پست‌بانک'),'sender'=>(string)($identity['sender']??'postbank'),'format'=>'structured'])];
    foreach($s['bank_profiles']??[] as $id=>$p)if(is_array($p)&&preg_match('/^[a-f0-9]{16}$/D',(string)$id))$profiles[$id]=array_merge($p,['id'=>(string)$id]);
    return $profiles;
}
function dsPaySaveBank(array &$s,string $id,string $name,string $sender,string $account,string $card,string $format,bool $manual,bool $auto,string $sample,int $now,bool $simple=false): string{
    $name=trim($name);$sender=dsSender($sender);
    $account=preg_replace('/[\s-]/u','',dsNormalize($account))??'';
    $card=preg_replace('/[\s-]/u','',dsNormalize($card))??'';
    if($name===''||strlen($name)>100||!preg_match('/^[\p{L}\p{N}+]{2,40}$/uD',$sender)||!preg_match('/^\d{6,24}$/D',$account)||!preg_match('/^\d{16}$/D',$card)||!in_array($format,['review','structured'],true))throw new InvalidArgumentException('invalid_bank_profile');
    if($id===''){
        if(count($s['bank_profiles']??[])>=20)throw new InvalidArgumentException('bank_limit');
        $id=bin2hex(random_bytes(8));
    }elseif(!isset($s['bank_profiles'][$id]))throw new InvalidArgumentException('unknown_bank');
    foreach(dsPayProfiles($s) as $otherId=>$other){
        if((string)$otherId===$id)continue;
        if($account===($other['account']??'')||$card===($other['card']??''))throw new InvalidArgumentException('duplicate_bank_destination');
    }
    if($format==='review'&&($manual||$auto))throw new InvalidArgumentException('review_only_bank');
    $old=$s['bank_profiles'][$id]??null;
    $p=['name'=>$name,'sender'=>$sender,'account'=>$account,'card'=>$card,'format'=>$format,'manual'=>$manual,'auto'=>$auto,'enabled_at'=>$now];
    $changed=!is_array($old);
    foreach(['sender','account','card','format','manual','auto'] as $k)if(($old[$k]??null)!==$p[$k])$changed=true;
    if(!$changed)$p['enabled_at']=(int)$old['enabled_at'];
    if(!$simple&&($manual||$auto)&&$changed&&dsPayNotice(trim($sample),$p,$now)===null)throw new InvalidArgumentException('sample_not_compatible');
    $s['bank_profiles'][$id]=$p;
    return $id;
}
// A four-field registration is an explicit opt-in for future compatible deposit notices.
// Same destination retries are idempotent and preserve the original activation time.
function dsPayRegisterBank(array &$s,string $name,string $sender,string $account,string $card,int $now,string $id=''): array{
    $name=trim($name);$sender=dsSender($sender);
    $account=preg_replace('/[\s-]/u','',dsNormalize($account))??'';
    $card=preg_replace('/[\s-]/u','',dsNormalize($card))??'';
    if($name===''||strlen($name)>100||!preg_match('/^[\p{L}\p{N}+]{2,40}$/uD',$sender)||!preg_match('/^\d{6,24}$/D',$account)||!preg_match('/^\d{16}$/D',$card))throw new InvalidArgumentException('invalid_bank_profile');
    $profiles=dsPayProfiles($s);$found='';
    foreach($profiles as $k=>$p){
        if($p['account']===$account||$p['card']===$card){
            if($p['account']!==$account||$p['card']!==$card)throw new InvalidArgumentException('bank_destination_conflict');
            $found=(string)$k;
        }
    }
    if($id!==''&&isset($profiles[$id])&&$id!==$found)throw new InvalidArgumentException('bank_destination_conflict');
    if($found===''&&$sender==='postbank'&&$profiles['postbank']['account']===''&&$profiles['postbank']['card']==='')$found='postbank';
    if($found==='postbank'){
        $old=$profiles['postbank'];
        dsPaySavePolicy($s,$account,$card,true,true,$now);
        $s['legacy_bank_identity']=['name'=>$name,'sender'=>$sender];
        if($old['sender']!==$sender)$s['payment_policy']['enabled_at']=$now;
    }else{
        $found=dsPaySaveBank($s,$found,$name,$sender,$account,$card,'structured',true,true,'',$now,true);
    }
    return dsPayProfiles($s)[$found];
}
function dsPayPauseBank(array &$s,string $id,int $now): array{
    $profiles=dsPayProfiles($s);
    if(!isset($profiles[$id]))throw new InvalidArgumentException('unknown_bank');
    $p=$profiles[$id];
    if($id==='postbank')dsPaySavePolicy($s,$p['account'],$p['card'],false,false,$now);
    else{
        $s['bank_profiles'][$id]['manual']=false;
        $s['bank_profiles'][$id]['auto']=false;
        $s['bank_profiles'][$id]['enabled_at']=$now;
    }
    return dsPayProfiles($s)[$id];
}
function dsPayRegisteredBanks(array $s): array{
    return array_values(array_filter(dsPayProfiles($s),fn($p)=>$p['account']!==''&&$p['card']!==''));
}
// Sender restricts automatic messages. Manual notices must identify exactly one configured destination.
// Review-only profiles never execute financial operations; no guessed parser or fallback amount.
function dsPaySelectProfile(array $profiles,string $body,?string $sender,?int $reference=null): array{
    $matches=[];$review=false;
    foreach($profiles as $p){
        if($sender!==null&&($p['sender']??'')!==dsSender($sender))continue;
        if(($p['format']??'review')==='review'){$review=true;continue;}
        $n=dsPayNotice($body,$p,$reference);
        if($n!==null)$matches[]=['policy'=>$p,'notice'=>$n];
    }
    if(count($matches)>1)return ['result'=>'ambiguous_payment'];
    // A review-only account may share the masked destination; block manual inference if it can match.
    if(count($matches)===1){
        $m=$matches[0];
        foreach($profiles as $p){
            if(($p['format']??'')!=='review'||($sender!==null&&($p['sender']??'')!==dsSender($sender)))continue;
            if(dsPayNotice($body,$p,$reference)!==null)return ['result'=>'ambiguous_payment'];
        }
        return $m;
    }
    return ['result'=>$review?'review':'bank_format_or_account'];
}
// Refah omits the year. Resolve only the most recent valid Jalali date within 24h
// of the receipt/reference, including the Nowruz year boundary. Never guess a future date.
function dsPayRefahNotice(string $body,array $policy,?int $reference): ?array{
    $r=dsRefahFields($body);
    if(!$r||$reference===null||$reference<=0||$policy['account']!==$r['account']||$policy['card']===''||!function_exists('pnvParseJalaliDateTime'))return null;
    $year=(int)substr(pnvFormatJalaliDate($reference),0,4);
    $clock=sprintf('%02d:%02d',$r['hour'],$r['minute']);
    $candidates=[];
    foreach([$year,$year-1] as $y){
        $date=sprintf('%04d/%02d/%02d',$y,$r['month'],$r['day']);
        $at=pnvParseJalaliDateTime($date.' '.$clock);
        if($at>0&&$at<=$reference&&$at>=$reference-86400&&pnvFormatJalaliDate($at)===$date&&pnvFormatTehranTime($at)===$clock)$candidates[]=[$date,$at];
    }
    if(count($candidates)!==1)return null;
    [$date,$at]=$candidates[0];
    $key=hash('sha256',implode('|',[$r['account'],$date,$clock,$r['amount'],$r['balance']]));
    // An identical yearless notice must never be treated as a fresh credit in a later year.
    $finger=hash('sha256',implode('|',['refah',$r['account'],$r['month'],$r['day'],$clock,$r['amount'],$r['balance']]));
    return ['key'=>$key,'amount'=>$r['amount'],'at'=>$at,'latest_at'=>$at+59,'date'=>$date,'time'=>$clock,'balance'=>$r['balance'],'refah_fingerprint'=>$finger];
}
function dsPayNotice(string $body,array $policy,?int $reference=null): ?array{
    if(strlen($body)>499||!dsDeposit($body))return null;
    if(dsRefahHeader($body))return dsPayRefahNotice($body,$policy,$reference);
    $s=preg_replace('/\p{Cf}/u','',dsNormalize($body))??'';
    $s=str_replace(["\r\n","\r"],"\n",$s);
    // Explicit destination labels are also used by other banks. Never infer a destination from arbitrary digits.
    $s=preg_replace('/^[ \t]*(?:شماره[ \t]+)?(حساب|کارت)[ \t]+مقصد[ \t]*[:：][ \t]*/mu','واریز به $1: ',$s)??$s;
    if(preg_match_all('/^[ \t]*واریز[ \t]+به[ \t]+(حساب|کارت)[ \t]*[:：]?[ \t]*([0-9][0-9 -]{2,30})[ \t]*$/mu',$s,$dest,PREG_SET_ORDER)!==1)return null;
    $number=preg_replace('/[ -]/','',$dest[0][2]);
    $account=$policy['account'];$card=$policy['card'];
    if($account===''||$card==='')return null;
    if($dest[0][1]==='حساب'?$number!==$account:($number!==$card&&$number!==substr($card,-4)))return null;
    $num='(?:\d{1,3}(?:,\d{3})+|\d{1,12})';
    // Accept a clearly labelled deposit amount with explicit unit, as well as the original plus format.
    // Normalize to the same canonical rial evidence; multiple amount lines still fail closed.
    $s=preg_replace_callback('/^[ \t]*مبلغ[ \t]+واریز[ \t]*[:：][ \t]*('.$num.')[ \t]*(ریال|تومان)[ \t]*$/mu',function($m){
        $v=(int)str_replace(',','',$m[1]);return '+'.($m[2]==='تومان'?$v*10:$v);
    },$s)??$s;
    if(preg_match_all('/^[ \t]*(?:\+[ \t]*('.$num.')|('.$num.')[ \t]*\+)[ \t]*(?:ریال)?[ \t]*$/mu',$s,$a,PREG_SET_ORDER)!==1)return null;
    $amount=(int)str_replace(',','',$a[0][1]!==''?$a[0][1]:$a[0][2]);
    if($amount<1000||$amount>999999999999)return null;
    if(preg_match_all('/^[ \t]*(?:تاریخ[ \t]*[:：][ \t]*)?(1[34]\d{2})\/(\d{1,2})\/(\d{1,2})[ \t]*$/mu',$s,$d,PREG_SET_ORDER)!==1)return null;
    if(preg_match_all('/^[ \t]*(?:ساعت[ \t]*[:：][ \t]*)?(\d{1,2}):(\d{2})(?::(\d{2}))?[ \t]*$/mu',$s,$t,PREG_SET_ORDER)!==1)return null;
    if(preg_match_all('/^[ \t]*(?:مانده|موجودی)[ \t]*[:：]?[ \t]*('.$num.')[ \t]*(ریال|تومان)?[ \t]*$/mu',$s,$b,PREG_SET_ORDER)!==1)return null;
    $date=sprintf('%04d/%02d/%02d',(int)$d[0][1],(int)$d[0][2],(int)$d[0][3]);
    $clock=sprintf('%02d:%02d',(int)$t[0][1],(int)$t[0][2]);
    if((int)$t[0][1]>23||(int)$t[0][2]>59||!function_exists('pnvParseJalaliDateTime'))return null;
    $second=isset($t[0][3])&&$t[0][3]!==''?(int)$t[0][3]:null;
    if($second!==null&&$second>59)return null;
    $at=pnvParseJalaliDateTime($date.' '.$clock);
    if($at<=0||pnvFormatJalaliDate($at)!==$date||pnvFormatTehranTime($at)!==$clock)return null;
    $balance=(int)str_replace(',','',$b[0][1]);
    if(($b[0][2]??'')==='تومان')$balance*=10;
    // Account/card SMS variants referring to the same deposit share this identity.
    $key=hash('sha256',implode('|',[$account,$date,$clock,$amount,$balance]));
    // Keep the existing minute-based identity across SMS variants. Use an interval only when seconds are absent.
    return ['key'=>$key,'amount'=>$amount,'at'=>$at+($second??0),'latest_at'=>$at+($second??59),'date'=>$date,'time'=>$clock,'balance'=>$balance];
}
// The receiving profile was resolved from the actual bank notice. Checkout
// card preference must never filter or break ties between same-amount orders.
function dsPayDecision(array $orders,array $p,array $n,int $now,int $grace,?callable $verifyPanelRenewal=null): array{
    $eligible=[];$used=[];$panelRenewed=[];$ambiguous=false;
    $at=$n['at'];$amount=$n['amount'];
    $latest=min($now,(int)($n['latest_at']??$at));
    foreach($orders as $o){
        if(!is_array($o)||empty($o['id'])||!empty($o['free_request'])||dsOrderAmount($o)!==$amount)continue;
        $status=(string)($o['status']??'');
        $created=(int)($o['created_at']??0);$expiry=(int)($o['expires_at']??0);
        $compatible=$created>0&&$created<=$latest&&$expiry>0&&$at<=$expiry+$grace;
        // A verified terminal CSV/provision record takes precedence over stale JSON, for both purchase and renewal.
        // This is a local read-only projection; no order, CSV, subscription or payment claim is changed.
        $panelProof=null;
        if($compatible&&$verifyPanelRenewal!==null&&in_array($status,['waiting','expired','paid','payment_received','processing','payment_received_provision_failed'],true)){
            $proof=$verifyPanelRenewal($o);
            if(is_array($proof)&&($proof['id']??null)===$o['id']&&($proof['status']??'')==='paid'){
                $panelProof=$proof;$o=$proof;$status='paid';
            }
        }
        if(in_array($status,['paid','payment_received','processing','payment_received_provision_failed'],true)){
            $oldRef=(int)($o['payment_received_at']??0)?:(int)($o['paid_at']??0);
            $old=dsPayNotice((string)($o['matched_text']??''),$p,$oldRef);
            if($old&&isset($n['refah_fingerprint'],$old['refah_fingerprint'])&&hash_equals($n['refah_fingerprint'],$old['refah_fingerprint'])&&!hash_equals($n['key'],$old['key'])){$ambiguous=true;continue;}
            if($old&&hash_equals($old['key'],$n['key'])){$used[]=$o;continue;}
            $received=(int)($o['payment_received_at']??0)?: (int)($o['paid_at']??0);
            // A prior same-amount order without comparable bank evidence is ambiguous, not a new payment.
            if(!$old&&(($received>0&&abs($received-$at)<=86400)||($created>0&&abs($created-$at)<=86400))){
                // A panel-confirmed renewal is an order-status report, not attribution of this SMS.
                // Keep all competing or unverifiable candidates ambiguous.
                $paid=(int)($o['paid_at']??0);
                if($status==='paid'&&trim((string)($o['matched_text']??''))===''&&$compatible&&$paid>=$at&&$paid<=$now&&($panelProof!==null||(($o['type']??'')==='تمدید'&&(int)($o['provision_synced_at']??0)>0)))$panelRenewed[]=['order'=>$o,'verified'=>$panelProof!==null];
                else $ambiguous=true;
            }
            continue;
        }
        // A minute-only SMS represents [HH:mm:00, HH:mm:59], not an exact second.
        // Never allow an order in a later minute, a future order, or an expired grace window.
        if(!in_array($status,['waiting','expired'],true)||$created<=0||$created>$latest||$expiry<=0||$at>$expiry+$grace||$now>$expiry+$grace)continue;
        $eligible[]=$o;
    }
    if(count($panelRenewed)>0){
        if(count($panelRenewed)===1&&!$ambiguous&&count($eligible)===0&&count($used)===0&&$verifyPanelRenewal!==null){
            $candidate=$panelRenewed[0];$o=$candidate['order'];
            if($candidate['verified']||$verifyPanelRenewal($o)===true)return ['result'=>'already_confirmed','order'=>$o,'confirmation_basis'=>($o['type']??'')==='تمدید'?'verified_panel_renewal':'verified_panel_purchase'];
        }
        return ['result'=>'ambiguous_payment'];
    }
    if(count($used)===1&&!$ambiguous)return ['result'=>($used[0]['status']==='paid'?'already_confirmed':'previously_received'),'order'=>$used[0]];
    if(count($used)>0||$ambiguous||count($eligible)>1)return ['result'=>'ambiguous_payment'];
    if(count($eligible)!==1)return ['result'=>'unmatched_payment'];
    return ['result'=>'ready','order'=>$eligible[0]];
}
// Read-only: require one exact CSV renewal and the existing engine's persisted provisioning evidence.
function dsPayVerifyPanelRenewal(array $o,array $rows,callable $bind,callable $verify): bool{
    $matches=[];
    foreach($rows as $row)if(is_array($row)&&$bind($o,$row))$matches[]=$row;
    if(count($matches)!==1||trim((string)($matches[0][6]??''))!=='تایید شد')return false;
    $e=$verify($matches[0],$o);
    $link=trim((string)($o['link']??''));
    return !empty($e['ok'])&&$link!==''&&$link===trim((string)($e['link']??''));
}
// Exact transaction identity, independent of pending/confirmed status. Renewal targets may be normalized
// by the core engine; its strict user/tracking/time/type/amount/plan binding remains authoritative.
function dsPayPanelRowMatches(array $o,array $row): bool{
    $type=(string)($o['type']??'');
    if(!in_array($type,['خرید','تمدید'],true)||empty($o['id'])||trim((string)($o['user']??''))===''||trim((string)($o['plan']??''))==='')return false;
    $code=(int)($o['code']??0);$created=(int)($o['created_at']??0);
    if($code<=0||$created<=0||dsOrderAmount($o)<=0)return false;
    return (string)($row[0]??'')===(string)$o['user']
      &&(string)($row[3]??'')==='AUTO-'.str_pad((string)$code,4,'0',STR_PAD_LEFT)
      &&(string)($row[9]??'')===$type
      &&(string)($row[2]??'')===(string)$o['plan']
      &&(int)($row[8]??0)===$created&&(int)($row[12]??0)===dsOrderAmount($o)&&(int)($row[13]??0)===$code
      &&($type==='تمدید'||((string)($o['subname']??'')!==''&&(string)($row[1]??'')===(string)$o['subname']));
}
function dsPayVerifiedPanelOrder(array $o,array $rows,callable $readStore,callable $transactionKey,int $now): ?array{
    $matches=[];
    foreach($rows as $row)if(is_array($row)&&dsPayPanelRowMatches($o,$row))$matches[]=$row;
    if(count($matches)!==1||trim((string)($matches[0][6]??''))!=='تایید شد')return null;
    $row=$matches[0];$key=$transactionKey($row);$store=$readStore($key);
    if(!is_array($store)||($store['state']??'')!=='done'||($store['transaction_id']??'')!==$key||empty($store['result']['ok']))return null;
    $link=trim((string)($row[7]??''));$resultLink=trim((string)($store['result']['link']??''));
    if(!filter_var($link,FILTER_VALIDATE_URL)||!preg_match('#^https?://#i',$link)||$link!==$resultLink)return null;
    $oldLink=trim((string)($o['link']??''));
    if($oldLink!==''&&$oldLink!==$link)return null;
    $done=(int)($store['done_at']??0);
    if($done<(int)$o['created_at']||$done>$now)return null;
    // Do not change JSON or claim this SMS: expose only the verified completed order.
    $o['status']='paid';$o['paid_at']=$done;
    return $o;
}
function dsPayCsvMatches(array $o,array $row): bool{
    $target=($o['type']??'')==='تمدید'?($o['sub']??''):($o['subname']??'');
    return $target!==''&&in_array($o['type']??'',['خرید','تمدید'],true)
      &&(string)($row[0]??'')===(string)($o['user']??'')
      &&(string)($row[1]??'')===(string)$target
      &&(string)($row[2]??'')===(string)($o['plan']??'')
      &&(string)($row[3]??'')==='AUTO-'.(string)($o['code']??'')
      &&(int)($row[8]??0)===(int)($o['created_at']??0)
      &&(string)($row[9]??'')===(string)$o['type']
      &&(int)($row[12]??0)===dsOrderAmount($o)
      &&(int)($row[13]??0)===(int)($o['code']??0)
      &&in_array(trim((string)($row[6]??'')),['','درحال بررسی','در حال بررسی'],true);
}
function dsPayResult(string $result,?array $o=null): array{
    return ['result'=>$result,'order'=>$o===null?null:dsOrderReport($o),'checked_at'=>time()];
}
function dsPayRecord(array &$s,string $id,array $result): void{
    foreach($s['messages'] as &$m){if(($m['id']??'')===$id){$m['execution']=$result;break;}}unset($m);
}
// Look ahead only to diagnose yearless Refah notices. Never advance the execution clock.
function dsPayClockCandidate(array $profiles,string $body,string $sender,int $reference): ?array{
    if($reference<=0 || !dsRefahHeader($body))return null;
    $selection=dsPaySelectProfile($profiles,$body,$sender,$reference+86400);
    if(!isset($selection['notice']) || $selection['notice']['at']<=$reference)return null;
    return $selection;
}

function dsPayClockToken(array $device,array $policy,string $id): string{
    return hash('sha256',serialize([$device,$policy,$id]));
}

function dsPayClockRun(int $now,?array $runtime=null): array{
    $state=$runtime['state']??'dsState';
    $jobs=$state(static function(array &$s)use($now){
        return array_filter($s['messages'],static fn($m)=>
            ($m['source']??'')==='sms' && ($m['execution']['result']??'')==='clock_pending'
            && ($m['execution']['due_at']??PHP_INT_MAX)<=$now);
    },false);
    $counts=[];
    foreach($jobs as $m){
        $id=$m['id'];
        $pending=$m['execution'];
        $auth=static function(array $s)use($id,$pending): bool{
            $p=dsPayProfiles($s)[$pending['bank_id']]??null;
            if(!$p||empty($s['device'])||empty($p['auto'])||
               !hash_equals($pending['binding'],dsPayClockToken($s['device'],$p,$id)))return false;
            foreach($s['messages'] as $entry)if($entry['id']===$id)return ($entry['execution']??null)===$pending;
            return false;
        };
        $profiles=$state(static fn(array &$s)=>$auth($s)?dsPayProfiles($s):null,false);
        $reference=min($m['received_at'],$m['saved_at']);
        $match=$profiles?dsPayClockCandidate($profiles,$m['body'],$m['sender'],$reference):null;
        $result=dsPayResult('clock_review');
        if($match && $match['policy']['id']===$pending['bank_id'] &&
           $match['notice']['at']===$pending['due_at'] && $pending['due_at']-$reference<=120 &&
           $now-$reference<=86400){
            $result=dsPayProcess($auth,$match,$id,$m['body'],false,$now,$state,$runtime,$pending['due_at'],$reference);
        }
        $state(static function(array &$s)use($id,$pending,$result){
            foreach($s['messages'] as &$row){
                if($row['id']!==$id)continue;
                $old=$row['execution']??[];
                if($old===$pending || (($old['result']??'')==='processing' && isset($result['order']['id']) &&
                   ($old['order']['id']??null)===$result['order']['id']))$row['execution']=$result;
                break;
            }
        });
        $code=$result['result'];
        $counts[$code]=($counts[$code]??0)+1;
    }
    return $counts;
}

function dsPayExecute(string $key,array $payload,int $now,?array $runtime=null): array{
    $type=$payload['type']??'';
    $manual=$type==='manual_verified'&&($payload['bank_verified']??false)===true;
    $id=(string)($payload['event_id']??'');$body=trim((string)($payload['body']??''));
    $state=$runtime['state']??'dsState';
    $profiles=$state(function(array &$s)use($key){return dsAuth($s,$key)?dsPayProfiles($s):null;},false);
    if(!$profiles||(!$manual&&$type!=='sms'))return dsPayResult('review');
    if($runtime===null)require_once '/var/www/html/instant_pay_lib.php';
    $reference=$manual?$now:min($now,(int)($payload['received_at']??$now));
    $selected=dsPaySelectProfile($profiles,$body,$manual?null:(string)($payload['sender']??''),$reference);
    $authorized=static fn(array $s)=>dsAuth($s,$key);
    $observed=null;
    if(!$manual && ($selected['result']??'')==='bank_format_or_account'){
        $candidate=dsPayClockCandidate($profiles,$body,(string)($payload['sender']??''),$reference);
        if($candidate){
            $policy=$candidate['policy'];
            $due=$candidate['notice']['at'];
            if(empty($policy['auto']))return dsPayResult('payment_disabled');
            if($due-$reference>120)return dsPayResult('clock_review');
            if($reference<$policy['enabled_at'])return dsPayResult('payment_outside_window');
            if($due>$now){
                $device=$state(static fn(array &$s)=>$authorized($s)?$s['device']:null,false);
                if(!$device)return dsPayResult('review');
                return dsPayResult('clock_pending')+['due_at'=>$due,'bank_id'=>$policy['id'],
                    'binding'=>dsPayClockToken($device,$policy,$id)];
            }
            $selected=$candidate;
            $observed=$reference;
            $reference=$due;
        }
    }
    if(!isset($selected['policy']))return dsPayResult($selected['result']);
    return dsPayProcess($authorized,$selected,$id,$body,$manual,$now,$state,$runtime,$reference,$observed);
}

function dsPayProcess(callable $authorized,array $selected,string $id,string $body,bool $manual,int $now,
                      callable $state,?array $runtime,int $reference,?int $observed): array{
    $p=$selected['policy'];$n=$selected['notice'];
    if($manual?!$p['manual']:!$p['auto'])return dsPayResult('payment_disabled');
    if($runtime===null){
        require_once '/var/www/html/instant_pay_lib.php';
        $runtime=['lock'=>'instantPayWithStoreLock','orders'=>'dsOrderSnapshot','grace'=>'instantPayMatchGraceSeconds','rows'=>'xuiLoadPayments','approve'=>'instantPayMarkPaid','verify_panel_order'=>fn(array $o,array $rows,int $now)=>dsPayVerifiedPanelOrder($o,$rows,'xuiRenewProvisionStoreRead','xuiPaymentRowProvisionKey',$now)];
    }
    if($n['at']<$now-86400||$n['at']>$now||(!$manual&&$n['at']<$p['enabled_at']))return dsPayResult('payment_outside_window');
    // Persist a claim before entering the existing financial engine. No uncertain retry.
    // The existing store lock serializes direct calls with the legacy Instant Pay engine.
    $result=$runtime['lock'](function()use($authorized,$p,$n,$id,$body,$manual,$now,$state,$runtime,$reference,$observed){
        $orders=$runtime['orders']();
        if(!$orders['available'])return dsPayResult('orders_unavailable');
        $rows=$runtime['rows']();
        $verify=isset($runtime['verify_panel_order'])?fn(array $o)=>$runtime['verify_panel_order']($o,$rows,$now):($runtime['verify_panel_renewal']??null);
        $decision=dsPayDecision($orders['orders'],$p,$n,$now,$runtime['grace'](),$verify);
        if($decision['result']!=='ready'){
            $report=dsPayResult($decision['result'],$decision['order']??null);
            if(isset($decision['confirmation_basis']))$report['confirmation_basis']=$decision['confirmation_basis'];
            return $report;
        }
        $o=$decision['order'];
        if($observed!==null && $o['created_at']>$observed)return dsPayResult('clock_review');
        $idx=(int)($o['csv_index']??-1);
        if($idx<0||!isset($rows[$idx])||!dsPayCsvMatches($o,$rows[$idx]))return dsPayResult('order_binding_failed');
        $matches=0;foreach($rows as $row)if(is_array($row)&&dsPayCsvMatches($o,$row))$matches++;
        if($matches!==1)return dsPayResult('order_binding_failed');
        $claim=$state(function(array &$s)use($authorized,$p,$n,$id,$manual,$o){
            if(!$authorized($s)||(dsPayProfiles($s)[$p['id']]??null)!==$p)return 'payment_disabled';
            if(isset($s['payment_claims'][$n['key']]))return 'previous_attempt';
            foreach($s['payment_claims']??[] as $old)if(($old['order_id']??'')===$o['id']||(isset($n['refah_fingerprint'],$old['refah_fingerprint'])&&hash_equals($n['refah_fingerprint'],$old['refah_fingerprint'])))return 'previous_attempt';
            if(count($s['payment_claims']??[])>=20000)return 'payment_ledger_full';
            $s['payment_claims'][$n['key']]=['order_id'=>$o['id'],'event_id'=>$id,'claimed_at'=>time(),'source'=>$manual?'manual':'sms'];
            if(isset($n['refah_fingerprint']))$s['payment_claims'][$n['key']]['refah_fingerprint']=$n['refah_fingerprint'];
            dsPayRecord($s,$id,dsPayResult('processing',$o));
            return 'claimed';
        });
        if($claim!=='claimed')return dsPayResult($claim);
        try{
            $runtime['approve']((string)$o['id'],['amount'=>$n['amount'],'text'=>$body,'date'=>$n['date'],'time'=>$n['time']]);
        }catch(Throwable $e){error_log('direct payment execution: engine outcome uncertain');}
        // Never trust a generic success flag; read back the actual persisted order.
        $after=$runtime['orders']();
        if($after['available'])foreach($after['orders'] as $updated){
            if(!is_array($updated)||($updated['id']??'')!==$o['id'])continue;
            $evidence=dsPayNotice((string)($updated['matched_text']??''),$p,$reference);
            if(!$evidence||!hash_equals($evidence['key'],$n['key']))return dsPayResult('previous_attempt');
            return dsPayResult(match($updated['status']??''){
                'paid'=>(int)($updated['paid_at']??0)>0?'confirmed':'previous_attempt',
                'payment_received_provision_failed'=>'provision_failed',
                'processing','payment_received'=>'processing',
                default=>'previous_attempt'
            },$updated);
        }
        return dsPayResult('previous_attempt');
    });
    if(!is_array($result)||!isset($result['result']))return dsPayResult('previous_attempt');
    return $result;
}
// Refresh the visible conversation from durable evidence only. Never dispatch or replay a payment on feed.
function dsPayBuildVerifiedFeed(array $data,array $snapshot,int $now,array $policy,array $rows,callable $readStore,callable $transactionKey,int $grace,?array $profiles=null): array{
    foreach($data['inbox']??[] as $i=>$entry)unset($data['inbox'][$i]['execution']['binding']);
    if(!$snapshot['available'])return dsBuildFeed($data,$snapshot,$now);
    $verify=fn(array $o)=>dsPayVerifiedPanelOrder($o,$rows,$readStore,$transactionKey,$now);
    if($data['view']==='confirmed'){
        $since=max((int)$data['since'],$now-30*86400);
        foreach($snapshot['orders'] as &$o){
            if(!is_array($o)||($o['status']??'')==='paid'||(int)($o['created_at']??0)<$since-$grace-86400)continue;
            $verified=$verify($o);if($verified!==null)$o=$verified;
        }unset($o);
        return dsBuildFeed($data,$snapshot,$now);
    }
    $feed=dsBuildFeed($data,$snapshot,$now);
    foreach($feed['items'] as &$m){
        $messagePolicy=$policy;
        $reference=(int)($m['received_at']??0);
        if($profiles!==null){
            $selection=dsPaySelectProfile($profiles,(string)($m['body']??''),($m['source']??'')==='manual'?null:(string)($m['sender']??''),$reference);
            if(!isset($selection['policy']))continue;
            $messagePolicy=$selection['policy'];$n=$selection['notice'];
        }else $n=dsPayNotice((string)($m['body']??''),$messagePolicy,$reference);
        if(!$n)continue;
        // Only re-evaluate observed recent messages; never infer a new payment from an old notice.
        if($n['at']<$now-86400||$n['at']>$now)continue;
        if(($m['source']??'')==='manual'&&empty($m['verified_manual']))continue;
        $d=dsPayDecision($snapshot['orders'],$messagePolicy,$n,$now,$grace,$verify);
        if($d['result']==='already_confirmed'){
            $report=dsPayResult('already_confirmed',$d['order']);
            if(isset($d['confirmation_basis']))$report['confirmation_basis']=$d['confirmation_basis'];
            // Keep the original successful receipt label if the transaction was actually executed by Direct.
            if(($m['execution']['result']??'')==='confirmed'&&!isset($d['confirmation_basis']))$report['result']='confirmed';
            $m['execution']=$report;$m['order']=$report['order'];$m['result']=$report['result'];
        }elseif(($m['execution']['confirmation_basis']??'')==='verified_panel_renewal'||($m['execution']['confirmation_basis']??'')==='verified_panel_purchase'){
            // A previously reported panel confirmation must still have unambiguous current evidence.
            $m['result']=$d['result']==='ambiguous_payment'?'ambiguous_payment':'previous_attempt';$m['order']=null;
        }
    }unset($m);
    return $feed;
}
function dsPayDispatch(string $key,array $p,int $code,array $reply): array{
    if($code!==200||!in_array($p['type']??'',['sms','manual_verified'],true)||!in_array($reply['status']??'',['received','duplicate'],true))return $reply;
    try{
        if($reply['status']==='duplicate'){
            $previous=dsState(static function(array &$s)use($p,$key){
                if(dsAuth($s,$key))foreach($s['messages'] as $m){
                    if($m['id']===$p['event_id'] && ($m['execution']['result']??'')==='clock_pending')return $m['execution'];
                }
                return null;
            },false);
            if($previous)return $reply+['execution'=>dsPayResult('clock_pending')];
        }
        $execution=dsPayExecute($key,$p,time());
        if($execution['result']==='clock_pending' && $reply['status']==='duplicate'){
            // A deduplicated copy can have a different ID and no durable message slot.
            $stored=dsState(static function(array &$s)use($key,$p){
                if(dsAuth($s,$key))foreach($s['messages'] as $m)if($m['id']===$p['event_id'])return true;
                return false;
            },false);
            if(!$stored)return $reply+['execution'=>dsPayResult('review')];
        }
        dsState(function(array &$s)use($key,$p,$execution){if(dsAuth($s,$key))dsPayRecord($s,(string)$p['event_id'],$execution);});
        unset($execution['binding']);
        $reply['execution']=$execution;
    }catch(Throwable $e){error_log('direct payment execution: review required');$reply['execution']=dsPayResult('previous_attempt');}
    return $reply;
}
