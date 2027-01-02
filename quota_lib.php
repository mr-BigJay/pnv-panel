<?php
declare(strict_types=1);
require_once __DIR__.'/xui_lib.php';
require_once __DIR__.'/renew_reserve_lib.php';
require_once __DIR__.'/subscription_lib.php';

const PNV_FREEZE_MIN_BYTES = 10 * 1073741824;

function quotaCut(int $total,int $used,int $pct,string $basis): int {
    if($pct<1 || $pct>99 || $used<0 || $total<1024 || $used >= $total ||
       $basis!=='left') return 0;
    $base=$total-$used;
    if($base<PNV_FREEZE_MIN_BYTES)return 0;
    $amount=intdiv($base,100)*$pct+intdiv(($base%100)*$pct,100);
    return $total-$amount>=$used+1 && $total-$amount>=1024 ? $amount : 0;
}

function quotaInventory(): array {
    $out=[]; $cleared=[];
    foreach(xuiLoadPayments() as $r){
        if(trim($r[6]??'')!=='تایید شد')continue;
        $type=trim($r[9]??'');
        $url=trim($type==='تمدید'?($r[1]??''):(pnvPaymentRowIsBuy($type)?($r[7]??''):''));
        $u=trim($r[0]??'');
        if($u==='' || !preg_match("~^https?://[^/]+/sub/[a-zA-Z0-9]+/?$~D",$url) || !($p=xuiParseSubLink($url)))continue;
        if(!isset($cleared[$u]))$cleared[$u]=pnvUserClearedLinkLookup($u);
        if(isset($cleared[$u][pnvNormalizeSubLink($url)]))continue;
        $id=hash('sha256',$p['host'].'/'.$p['sub_id']);
        if(isset($out[$id]) && strcasecmp($u,$out[$id]['user'])!==0)$out[$id]['conflict']=true;
        else $out[$id]??=$p+['user'=>$u,'users'=>[]];
        if(!in_array($u,$out[$id]['users'],true))$out[$id]['users'][]=$u;
    }
    return $out;
}

// Index once per scan. Never use a numeric traffic row id as a client id.
function quotaIndex(array $inbounds): array {
    $out=[];
    foreach($inbounds as $b){
        $settings=$b['settings']??[];
        if(is_string($settings))$settings=json_decode($settings,true);
        $byEmail=[];
        foreach($settings['clients']??[] as $c)$byEmail[$c['email']??''][]=$c;
        foreach($b['clientStats']??[] as $t){
            $email=trim($t['email']??'');
            $rows=$byEmail[$email]??[];
            if(!$email || count($rows)>1)continue;
            $raw=$rows[0]??[];
            $sub=trim($raw['subId']??$t['subId']??'');
            $uuid=trim($raw['id']??$t['uuid']??'');
            if(!$sub || !$uuid || ctype_digit($uuid) ||
               (!empty($t['uuid']) && $t['uuid']!==$uuid) ||
               (!empty($t['subId']) && $t['subId']!==$sub))continue;
            foreach(['up','down','total','expiryTime'] as $k)
                if(!isset($t[$k]) || !preg_match('/^\d{1,18}$/D',(string)$t[$k]))continue 2;
            if(isset($raw['totalGB']) && (int)$raw['totalGB']!==(int)$t['total'])continue;
            $out[$sub][]= [
                'email'=>$email,'id'=>$uuid,'subId'=>$sub,'raw'=>$raw,'inbound'=>(int)($b['id']??0),
                'total'=>(int)$t['total'],'used'=>(int)$t['up']+(int)$t['down'],
                'expiry'=>(int)$t['expiryTime'],'enabled'=>!empty($t['enable']??$raw['enable']??false)
            ];
        }
    }
    return $out;
}

function quotaIdentity(array $c,array $s): string {
    return hash('sha256',serialize([$s['id'],$s['base_url'],$c['id'],$c['email'],$c['subId']]));
}

function quotaSet(array $s,array $c,int $target,callable $beforeWrite): bool {
    $path=rawurlencode($c['email']);
    $res=xuiApiRequest($s,'GET','/panel/api/clients/get/'.$path);
    if(!empty($res['success'])){
        $raw=$res['obj']['client']??$res['obj']??[];
        $norm=xuiNormalizeClientRecord($raw);
        if(!$norm || $norm['id']!==$c['id'] || $norm['email']!==$c['email'] ||
           $norm['subId']!==$c['subId'] || (int)($norm['totalGB']??-1)!==$c['total'] ||
           !isset($raw['enable'],$raw['expiryTime']) || (int)$raw['expiryTime']!==$c['expiry'])return false;
        $body=xuiModernClientUpdatePayload($norm,$target,$c['expiry']);
        $body['reset']=$raw['reset']??0;
        $body['enable']=$raw['enable'];
        $beforeWrite();
        xuiApiRequest($s,'POST','/panel/api/clients/update/'.$path,$body);
        return true;
    }
    if(!in_array((int)($res['http']??0),[404,405],true) || !$c['raw'] || !$c['inbound'] || (int)($c['raw']['expiryTime']??-1)!==$c['expiry'])return false;
    $raw=$c['raw'];
    $raw['totalGB']=$target;
    $beforeWrite();
    xuiApiRequestForm($s,'POST','/panel/api/inbounds/updateClient/'.rawurlencode($c['id']),[
        'id'=>(string)$c['inbound'],'settings'=>json_encode(['clients'=>[$raw]],JSON_THROW_ON_ERROR)
    ]);
    return true;
}

// A missing inbound row is not proof that a subscription was deleted.
function quotaDirectory(array $s,?string $search=null): ?array {
    $path=$search===null?'/panel/api/clients/list':
        '/panel/api/clients/list/paged?page=1&pageSize=200&search='.rawurlencode($search).'&filter=&protocol=&sort=email&order=ascend';
    $res=xuiApiRequest($s,'GET',$path);
    $obj=$res['obj']??null;
    if(empty($res['success']) || !is_array($obj))return null;
    $items=$obj['list']??$obj['clients']??$obj;
    if(!is_array($items) || !array_is_list($items) ||
        (int)($obj['total']??0)>count($items) || ($search!==null && count($items)>=200))return null;
    $out=[];
    foreach($items as $item){
        if(!is_array($item))return null;
        $client=xuiNormalizeClientRecord($item['client']??$item);
        if(!$client)return null;
        if($client['subId']!=='')$out[$client['subId']][]=$client;
    }
    return $out;
}

function quotaDirect(array $s,string $sub,string &$state): ?array {
    $list=quotaDirectory($s,$sub);
    if(empty($list[$sub]))$list=quotaDirectory($s)??$list;
    if($list===null){$state='api_error';return null;}
    $rows=$list[$sub]??[];
    if(!$rows){$state='missing';return null;}
    if(count($rows)!==1){$state='duplicate';return null;}
    $state='mismatch';
    $ref=$rows[0];
    if(empty($ref['email']))return null;
    $res=xuiApiRequest($s,'GET','/panel/api/clients/get/'.rawurlencode($ref['email']));
    if(empty($res['success'])){$state='api_error';return null;}
    $raw=$res['obj']['client']??$res['obj']??[];
    $c=xuiNormalizeClientRecord($raw);
    if(!$c || $c['subId']!==$sub || $c['email']!==$ref['email'] ||
       empty($c['id']) || ctype_digit($c['id']) ||
       (!empty($ref['id']) && !ctype_digit($ref['id']) && $ref['id']!==$c['id']) ||
       !isset($c['enable'],$c['expiryTime'],$c['totalGB']))return null;
    $traffic=xuiReadAbsoluteRenewTraffic($s,$c);
    if(!$traffic){$state='traffic_error';return null;}
    if($traffic['total']!==(int)$c['totalGB'] || $traffic['expiryTime']!==(int)$c['expiryTime'])return null;
    return ['id'=>$c['id'],'subId'=>$sub,'email'=>$c['email'],'total'=>$traffic['total'],
        'used'=>$traffic['up']+$traffic['down'],'expiry'=>$traffic['expiryTime'],
        'enabled'=>!empty($c['enable']) && !empty($traffic['enable']??true),'raw'=>[],'inbound'=>0];
}

function quotaLive(array $server,string $sub,bool $direct=false): ?array {
    if($direct){
        $state='';
        return quotaDirect($server,$sub,$state);
    }
    $rows=quotaIndex(xuiFetchInbounds($server))[$sub]??[];
    return count($rows)===1?$rows[0]:null;
}

function quotaState(array $c): string {
    if($c['expiry']>0 && $c['expiry']<=time()*1000)return 'expired';
    if($c['total']>0 && $c['total']<=$c['used'])return 'exhausted';
    if(!$c['enabled'])return 'disabled';
    if(!$c['total'])return 'unlimited';
    return $c['total']-$c['used']<PNV_FREEZE_MIN_BYTES?'below_min':'ready';
}

function quotaActive(array $c): bool {
    return $c['enabled'] && (!$c['expiry'] || $c['expiry']>time()*1000);
}

function quotaSave(array $job): void {
    $file=xuiLocksDir().'/quota-current.php';
    $body="<?php exit; ?>\n".json_encode($job,JSON_THROW_ON_ERROR);
    $tmp=$file.'.'.bin2hex(random_bytes(6)).'.php';
    if(file_put_contents($tmp,$body)!==strlen($body) || !rename($tmp,$file)){
        @unlink($tmp);
        throw new RuntimeException('storage');
    }
}
function quotaRead(): array {
    $file=xuiLocksDir().'/quota-current.php';
    if(!is_file($file))return [];
    return json_decode(explode("\n",file_get_contents($file),2)[1],true,512,JSON_THROW_ON_ERROR);
}

function quotaPreviewRow(array $p,array $c,array $s,array $job): array {
    $state=quotaState($c);
    return ['name'=>$c['email'],'identity'=>quotaIdentity($c,$s),
        'owner'=>hash('sha256',$p['user']),'total'=>$c['total'],'used'=>$c['used'],
        'expiry'=>$c['expiry'],'delta'=>$state==='ready'?quotaCut($c['total'],$c['used'],$job['pct'],$job['basis']):0,
        'state'=>$state];
}

function quotaScan(array &$job): void {
    $inventory=quotaInventory();
    if(!empty($job['pending'])){
        $key=array_pop($job['pending']);
        $p=$inventory[$key]??null;
        $r=&$job['rows'][$key];
        $state='mismatch';
        if($p && empty($p['conflict']) && $p['user']===($r['users'][0]??null) && ($s=xuiFindServerByHost($p['host']))){
            $c=quotaDirect($s,$p['sub_id'],$state);
            if($c)$r=quotaPreviewRow($p,$c,$s,$job)+$r;
            else $r['state']=$state==='missing' && $r['seen']?'mismatch':$state;
        }else $r['state']='mismatch';
        unset($r);
    }elseif($job['hosts']){
        $host=array_shift($job['hosts']);
        $server=xuiFindServerByHost($host);
        $inbounds=$server?xuiFetchInbounds($server):[];
        $map=quotaIndex($inbounds);
        $seen=[];
        foreach($inbounds as $b){
            $data=$b['settings']??[];
            if(is_string($data))$data=json_decode($data,true);
            foreach([$data['clients']??[],$b['clientStats']??[]] as $items)
                foreach($items as $client)$seen[$client['subId']??'']=true;
        }
        $loaded=false;
        foreach($inventory as $key=>$p){
            if($p['host']!==$host)continue;
            $sub=$p['sub_id'];
            $matches=$map[$sub]??[];
            $row=['name'=>$p['user'],'host'=>$host,'users'=>$p['users'],'delta'=>0];
            if(!empty($p['conflict']))$row['state']='conflict';
            elseif(!$server)$row['state']='unconfigured';
            elseif(count($matches)>1)$row['state']='duplicate';
            elseif(count($matches)===1)$row=quotaPreviewRow($p,$matches[0],$server,$job)+$row;
            else{
                if(!$loaded){$directory=quotaDirectory($server);$loaded=true;}
                if(count($directory[$sub]??[])>1)$row['state']='duplicate';
                elseif($directory!==null && !isset($directory[$sub]) && !isset($seen[$sub]) && $inbounds)$row['state']='missing';
                elseif(!$inbounds && $directory===null)$row['state']='api_error';
                else{
                    $row['state']='checking';
                    $row['seen']=isset($seen[$sub]) || isset($directory[$sub]);
                    $row['direct']=true;
                    $job['pending'][]=$key;
                }
            }
            $job['rows'][$key]=$row;
        }
    }
    if(!$job['hosts'] && empty($job['pending'])){
        $job['phase']='preview';
        $job['at']=time();
    }
}

// Persist intent before network I/O. Interrupted writes are reconciled by reads only.
function quotaOne(array &$job,string $key,?array $p): void {
    $r=&$job['rows'][$key];
    $undo=$job['phase']==='restoring';
    $writing=in_array($r['state'],['writing','returning'],true);
    $failure=$undo?'blocked':'skipped';
    if(!$writing)$r['state']=$failure;
    if(!$p || !empty($p['conflict']) || hash('sha256',$p['user'])!==$r['owner'])return;
    $s=xuiFindServerByHost($p['host']);
    if(!$s || !($lock=renewReserveClientLock($p['host'],$p['sub_id'],false)))return;
    try{
        $c=quotaLive($s,$p['sub_id'],!empty($r['direct']));
        if(!$c || quotaIdentity($c,$s)!==$r['identity'])return;
        if(!$writing){
            if(!$undo && (!quotaActive($c) || $c['expiry']!==$r['expiry'] ||
                $c['total']!==$r['total'] || $c['used']<$r['used']))return;
            if(!$undo){
                $r['used']=$c['used'];
                $r['delta']=quotaCut($c['total'],$c['used'],$job['pct'],'left');
                if(!$r['delta']){
                    $r['state']=quotaState($c);
                    return;
                }
            }
            if($undo && $c['total']<1024)return;
            $r['target']=$c['total']+($undo?1:-1)*$r['delta'];
            if(!quotaSet($s,$c,$r['target'],function()use(&$job,&$r,$undo){
                $r['state']=$undo?'returning':'writing';
                quotaSave($job);
            }))return;
            $c=quotaLive($s,$p['sub_id'],!empty($r['direct']));
        }
        if($c && quotaIdentity($c,$s)===$r['identity'] && $c['total']===$r['target']){
            $r['state']=$undo?'restored':'applied';
            $r[$undo?'restored_at':'applied_at']=time();
        }
    }finally{fclose($lock);}
}

function quotaAction(string $op,string $id,int $pct,string $basis): array {
    $lock=fopen(xuiLocksDir().'/quota.lock','c');
    if(!$lock || !flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('busy');
    try{
        $job=quotaRead();
        if($op==='status')return $job;
        if($id!==($job['id']??''))throw new RuntimeException('stale');
        $phase=$job['phase']??'empty';
        if($op==='preview' && in_array($phase,['empty','preview','closed'],true)){
            if($pct<1 || $pct>99 || $basis!=='left')throw new InvalidArgumentException();
            if($phase==='closed' && !copy(xuiLocksDir().'/quota-current.php',xuiLocksDir().'/quota-'.$id.'.php'))throw new RuntimeException();
            $job=['id'=>bin2hex(random_bytes(12)),'pct'=>$pct,'basis'=>$basis,'phase'=>'scanning',
                'hosts'=>array_values(array_unique(array_column(quotaInventory(),'host'))),'rows'=>[],'at'=>time()];
        }elseif($op==='apply' && $phase==='preview'){
            if(time()-$job['at']>1800)throw new RuntimeException('stale');
            $job['phase']='applying';
        }elseif($op==='restore' && in_array($phase,['active','applying','review'],true)){
            foreach($job['rows'] as &$row){
                if($row['state']==='ready')$row['state']='skipped';
                if($row['state']==='blocked')$row['state']='applied';
            }
            unset($row);
            $job['phase']='restoring';
        }elseif($op==='step' && $phase==='scanning'){
            quotaScan($job);
        }elseif($op==='step' && in_array($phase,['applying','restoring','review','active'],true)){
            $target=match($phase){
                'applying'=>['ready'],'restoring'=>['applied'],default=>[]
            };
            foreach($job['rows'] as $k=>$row){
                if(in_array($row['state'],$target,true)){
                    quotaOne($job,$k,quotaInventory()[$k]??null);
                    break;
                }
            }
        }elseif($op==='verify' && in_array($phase,['review','active'],true)){
            $inventory=quotaInventory();
            foreach($job['rows'] as $k=>$row){
                if(in_array($row['state'],['writing','returning'],true)){
                    quotaOne($job,$k,$inventory[$k]??null);
                    quotaSave($job);
                }
            }
        }else throw new RuntimeException('stale');
        $states=array_column($job['rows'],'state');
        if($job['phase']==='applying' && !in_array('ready',$states,true))$job['phase']='active';
        if($job['phase']==='restoring' && !in_array('applied',$states,true))$job['phase']='review';
        if(in_array($job['phase'],['active','review'],true) && !array_intersect($states,['writing','returning','blocked','applied']))$job['phase']='closed';
        quotaSave($job);
        return $job;
    }finally{fclose($lock);}
}
