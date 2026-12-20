<?php
// Called only by the existing authenticated user/admin APIs.
function chatChange(&$tickets,$user,$admin,$op,$post,$upload){
    $actor=$admin?'admin':'user';
    $idx=supportFindTicketIndex($tickets,$user);
    if ($op==='send') $idx=supportEnsureTicket($tickets,$user);
    if ($idx<0) throw new DomainException('گفتگو پیدا نشد');
    $t=&$tickets[$idx];
    $t['messages'] ??= [];
    $rows=&$t['messages'];
    $id=(string)($post['id']??'');
    $text=trim((string)($post['text']??''));
    if(strlen($text)>32000) throw new DomainException('متن پیام بیش از حد طولانی است');
    if($op==='send'){
        if(!preg_match('/^[a-f0-9]{32}$/D',$id)) throw new DomainException('شناسه نامعتبر');
        foreach($rows as $m) if($m['id']===$id) return [false,null];
        $reply=$post['reply_to']??'';
        $quote=supportBuildReplyPreview([$t],$reply);
        if($reply && !$quote) throw new DomainException('پیام اصلی حذف شده');
        if($upload && ($upload['error']??4)!==UPLOAD_ERR_OK) throw new DomainException('بارگذاری تصویر ناموفق بود');
        $img=supportHandleUpload($upload,__DIR__.'/uploads/support','/uploads/support');
        if(!empty($img['error'])) throw new DomainException($img['error']);
        if(!$img['path'] && $text==='') throw new DomainException('پیام خالی است');
        $m=supportMessageMeta()+['id'=>$id,'text'=>$text,'image'=>$img['path'],'sender'=>$actor,
            'seen_by_user'=>!$admin,'seen_by_admin'=>$admin,'reply_to'=>$quote];
        $rows[]=$m;
        $t['status']=$admin?'answered':'open';
        return [true,$admin?null:$m];
    }
    if($op==='seen'){
        $last=array_search($id,array_column($rows,'id'),true);
        $dirty=false;
        $field='seen_by_'.$actor;
        if($last!==false) foreach($rows as $k=>$m){
            if($k>$last) break;
            if($m['sender']!==$actor && empty($m[$field])){
                $rows[$k][$field]=true;
                $dirty=true;
            }
        }
        return [$dirty,null];
    }
    if($admin && $op==='close'){
        $t['status']='closed';
        return [true,null];
    }
    foreach($rows as $i=>$m){
        if($m['id']!==$id) continue;
        if($op==='edit' && $text!=='' && $m['sender']===$actor && ($admin || supportUserCanEditMessage($m))){
            $rows[$i]['text']=$text;
            $rows[$i]['edited']=true;
        }elseif($op==='delete' && ($admin || ($m['sender']===$actor && supportUserCanDeleteMessage($m)))){
            array_splice($rows,$i,1);
        }else break;
        foreach($rows as $j=>$r) if(($r['reply_to']['id']??null)===$id)
            $rows[$j]['reply_to']['text']=$op==='delete'?'پیام حذف شد':mb_substr($text,0,80);
        return [true,null];
    }
    throw new DomainException('پیام موجود نیست یا زمان انجام این کار گذشته است');
}

function chatContext($user){
    require_once __DIR__.'/subscription_lib.php';
    require_once __DIR__.'/renew_reserve_lib.php';
    require_once __DIR__.'/sub_usage_lib.php';
    $cache=subUsageLoadCache();
    $reserved=[];
    foreach(renewReserveListForUser($user,['reserved','activating','ambiguous','activation_failed']) as $row)
        $reserved[renewReserveForLink($row['sub_link']??'')]=$row['status']??'';
    $lines=[];
    foreach(pnvLoadUserActiveSubscriptions($user,false) as $sub){
        $link=$sub['link'];
        $key=renewReserveForLink($link);
        $v=$cache[subUsageCacheKey($link)]??[];
        $volume=$v['volume']??[];
        $time=$v['time']??[];
        $lines[]=implode("\n",array_filter([$v['email']??$sub['name'],$key,$sub['plan_text']??'',
            isset($volume['used_bytes'])?'مصرف '.subUsageFormatBytes($volume['used_bytes']):'',
            $volume['label']??'', $time['label']??'',
            !empty($time['expire_ts'])?'انقضا '.pnvFormatJalaliDate($time['expire_ts']):'',
            isset($reserved[$key])?'رزرو • '.$reserved[$key]:'']));
    }
    $latest=[];
    foreach(xuiLoadPayments() as $row){
        if(!pnvPaymentUsernameMatches($row[0]??'',$user)) continue;
        $kind=trim($row[9]??'')?:'خرید';
        $line=implode(' • ',[$kind,$row[2]??'',$row[6]??'',$row[3]??'',$row[4]??'',$row[5]??'']);
        $latest[$kind]=$line;
        if(preg_match('/بررسی|انتظار/u',$row[6]??'')) $latest[]=$line;
    }
    return array_values(array_unique(array_merge($lines,array_values($latest))));
}

function chatDirectory(&$list){
    $directory=[];
    foreach(json_decode(@file_get_contents(__DIR__.'/db/users.json')?:'[]',true)?:[] as $person)
        $directory[$person['username']??'']['mobile']=$person['mobile']??'';
    $path=__DIR__.'/invoices/payments.csv';
    if(is_readable($path) && ($f=fopen($path,'r'))){
        while(($r=fgetcsv($f))!==false){
            $name=trim($r[1]??'');
            if($name!=='' && !str_contains($name,'/') && ($r[9]??'')!=='تمدید')
                $directory[$r[0]]['names'][$name]=true;
        }
        fclose($f);
    }
    foreach($list as &$entry){
        $d=$directory[$entry['user']]??[];
        $entry['mobile']=$d['mobile']??'';
        $entry['names']=array_keys($d['names']??[]);
    }
}

// Enable only on a pool sized for persistent connections. The normal FPM path
// uses short conditional reads and never parks a worker to wait for messages.
function chatEvents($file,$peer){
    header('Content-Type: text/event-stream');
    header('X-Accel-Buffering: no');
    for($i=0;$i<30 && !connection_aborted();$i++){
        clearstatcache();
        $revision=implode('-',[@fileinode($file),@filemtime($file),@filesize($file),@filemtime($peer)]);
        if($i===0 || $revision!==$previous){
            echo "data: ".$revision."\n\n";
            if(ob_get_level()) @ob_flush();
            flush();
        }
        $previous=$revision;
        usleep(500000);
    }
}

function chatEndpoint($file,$user,$admin){
    header('Cache-Control: no-store');
    $post=$_SERVER['REQUEST_METHOD']==='POST';
    if($post && !supportCsrfVerify($_POST['csrf']??null)){
        http_response_code(403);
        echo json_encode(['error'=>'نشست منقضی شده، صفحه را تازه کنید']);
        return;
    }
    session_write_close();
    try {
        $op=$post?($_POST['op']??''):'sync';
        if($post && $user==='') throw new DomainException('گفتگو انتخاب نشده');
        $prefix=dirname($file).'/.typing-'.hash('sha256',$user);
        $mine=$prefix.($admin?'a':'u');
        $peer=$prefix.($admin?'u':'a');
        $stream=getenv('PNV_CHAT_SSE')==='1';
        if(!$post && isset($_GET['events']) && $stream){
            chatEvents($file,$peer);
            return;
        }
        if($op==='typing'){
            touch($mine);
            echo '{}';
            return;
        }
        if($post && $op!=='search'){
            $lock=chatLock($file);
            $data=chatRead($file);
            [$dirty,$notice]=chatChange($data,$user,$admin,$op,$_POST,$_FILES['image']??[]);
            if($dirty) chatCommit($file,$data);
            unset($lock);
            if($op==='send' && is_file($mine)) @unlink($mine);
            echo '{"ok":true}';
            if($notice){
                if(function_exists('fastcgi_finish_request')) fastcgi_finish_request();
                try {supportNotifyTelegramAdmins($user,$notice);}catch(Throwable $e){error_log('Support notification failed');}
            }
            return;
        }
        if($admin && $user!=='' && isset($_GET['context'])){
            echo json_encode(['lines'=>chatContext($user)],JSON_INVALID_UTF8_SUBSTITUTE);
            return;
        }
        $limit=max(40,min(2000,(int)($_GET['limit']??40)));
        $query=trim((string)($_POST['q']??''));
        $typing=$user!=='' && is_file($peer) && filemtime($peer)>time()-5;
        $version=is_file($file)?hash_file('sha256',$file):'empty';
        $rev=hash('sha256',json_encode([$version,$limit,$query,$user,$admin]));
        if(($_GET['rev']??'')===$rev){
            echo json_encode(['typing'=>$typing]);
            return;
        }
        $data=chatRead($file);
        $items=[];$list=[];$status='';
        foreach($data as $t){
            if($admin) $list[]=['user'=>$t['user'],'preview'=>supportTicketPreview($t),
                'unread'=>supportAdminUnreadCount($t),'ts'=>supportTicketLastTimestamp($t),'status'=>$t['status']??'open'];
            if($t['user']!==$user || $user==='') continue;
            $items=$t['messages']??[];
            $status=$t['status']??'';
        }
        if($admin) chatDirectory($list);
        if($query!=='') $items=array_values(array_filter($items,static fn($m)=>mb_stripos($m['text']??'',$query)!==false));
        $messages=[];
        foreach(array_slice($items,-$limit) as $m){
            $messages[]=supportMessageForApi($m)+['seen'=>!empty($m[$admin?'seen_by_user':'seen_by_admin']),'read'=>!empty($m[$admin?'seen_by_admin':'seen_by_user'])];
        }
        echo json_encode(compact('messages','rev','list','typing','status','stream')+['more'=>count($items)>$limit],JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
    } catch(Throwable $e){
        http_response_code($e instanceof DomainException?422:500);
        if(!($e instanceof DomainException)) error_log('Support error: '.$e->getMessage());
        echo json_encode(['error'=>$e instanceof DomainException?$e->getMessage():'ارتباط با صندوق پیام برقرار نشد']);
    }
}
