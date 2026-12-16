<?php
// This file is included only by the authenticated Bale admin page.
if(!function_exists('pnvAdminIsLoggedIn') || !pnvAdminIsLoggedIn()) { http_response_code(403); exit; }
if(empty($_SESSION['bsm_csrf'])) $_SESSION['bsm_csrf']=bin2hex(random_bytes(32));
if(($_SERVER['REQUEST_METHOD'] ?? '')==='POST' && !hash_equals($_SESSION['bsm_csrf'], (string)($_POST['bsm_csrf'] ?? $_SERVER['HTTP_X_BSM_CSRF'] ?? ''))) { http_response_code(403); exit('CSRF check failed'); }
if(!isset($_GET['bsm'])) return;
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
if(($_SERVER['REQUEST_METHOD'] ?? '')!=='POST'){http_response_code(405); echo '{"ok":false}'; exit;}
$owner=hash('sha256',session_id()); session_write_close();
function bsmReply($v){echo json_encode($v,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE); exit;}
$input=json_decode(file_get_contents('php://input',false,null,0,4097),true);
if(!is_array($input)) bsmReply(['ok'=>false,'error'=>'invalid_input']);
$a=$input['action']??''; $c=baleLoadConfig();
// Cache only sanitized diagnostic results, never a token or bank message.
function bsmHealthFingerprint($c){
    return hash('sha256',json_encode([
        (bool)($c['enabled']??false),(string)($c['bot_token']??''),
        (string)($c['bot_username']??''),(string)($c['ingest_secret']??''),
        (string)($c['webhook_secret']??''),baleAdminChatIds($c)
    ],JSON_INVALID_UTF8_SUBSTITUTE));
}
function bsmHealthRead($c){
    $path='/var/lib/pnv-bale-manager/api-health.json';
    $raw=@file_get_contents($path,false,null,0,8192);
    $v=is_string($raw)?json_decode($raw,true):null;
    if(!is_array($v)||!is_string($v['fingerprint']??null)||!hash_equals(bsmHealthFingerprint($c),$v['fingerprint'])||!is_array($v['data']??null)) return null;
    $d=$v['data']; $at=(int)($d['checked_at']??0);
    if($at<=0||$at>time()+10) return null;
    $d['stale']=time()-$at>=300;
    return $d;
}
function bsmHealthWrite($c,$d){
    $dir='/var/lib/pnv-bale-manager';
    if(!is_dir($dir)) return false;
    $tmp=@tempnam($dir,'.api-health-');
    if($tmp===false) return false;
    try{
        if(dirname($tmp)!==$dir||!@chmod($tmp,0600))return false;
        $payload=json_encode(['fingerprint'=>bsmHealthFingerprint($c),'data'=>$d],JSON_INVALID_UTF8_SUBSTITUTE);
        if(!is_string($payload)||@file_put_contents($tmp,$payload,LOCK_EX)!==strlen($payload))return false;
        return @rename($tmp,$dir.'/api-health.json');
    }finally{if(is_file($tmp))@unlink($tmp);}
}
if($a==='api_check'){
    // Serialize remote checks across administrators/browser tabs; keep status reads nonblocking.
    $lock=@fopen('/var/lib/pnv-bale-manager/api-health.lock','c');
    if(!$lock)bsmReply(['ok'=>false,'error'=>'health_cache_unavailable']);
    @chmod('/var/lib/pnv-bale-manager/api-health.lock',0600);
    if(!flock($lock,LOCK_EX|LOCK_NB)){fclose($lock);bsmReply(['ok'=>false,'error'=>'health_check_running']);}
    try{
        $cached=bsmHealthRead($c);
        $force=($input['force']??false)===true;
        if($cached!==null&&time()-(int)$cached['checked_at']<($force?15:300)){
            $result=$cached;
        }else{
            $me=baleGetMe($c); $hook=baleApiRequest('getWebhookInfo',[],$c); $w=$hook['result']??[];
            $result=['enabled'=>!empty($c['enabled']),'token'=>!empty($c['bot_token']),'secret'=>!empty($c['ingest_secret']),'api'=>!empty($me['ok']),'username_match'=>strtolower(ltrim((string)($c['bot_username']??''),'@'))===strtolower((string)($me['result']['username']??'!')),'webhook'=>!empty($hook['ok']) && ($w['url']??'')==='https://panel.ticketin.ir/bale-webhook.php','pending'=>isset($w['pending_update_count'])?(int)$w['pending_update_count']:null,'last_error_date'=>isset($w['last_error_date'])?(int)$w['last_error_date']:null,'admins'=>count(baleAdminChatIds($c)),'checked_at'=>time(),'stale'=>false];
            // If configuration changed during the network call, discard the obsolete result.
            if(!hash_equals(bsmHealthFingerprint($c),bsmHealthFingerprint(baleLoadConfig())))$result=null;
            elseif(!bsmHealthWrite($c,$result))$result=false;
        }
    }finally{flock($lock,LOCK_UN);fclose($lock);}
    if($result===null)bsmReply(['ok'=>false,'error'=>'health_config_changed']);
    if($result===false)bsmReply(['ok'=>false,'error'=>'health_cache_unavailable']);
    bsmReply(['ok'=>true,'data'=>$result]);
}
if($a==='admin_test'){
    $ids=baleAdminChatIds($c); $n=0; foreach(array_slice($ids,0,5) as $id){ $r=baleSendMessage($id,'PNV HEALTHCHECK',[],$c); if(!empty($r['ok'])) $n++; }
    bsmReply(['ok'=>count($ids)>0 && $n===count($ids),'data'=>['sent'=>$n,'total'=>count($ids)]]);
}
$allowed=['status','start','stop','restart','repair','restore','login_begin','login_code','login_resend','login_cancel','login_apply','test_ingest','test_forward','test_all','auto'];
if(!in_array($a,$allowed,true)) bsmReply(['ok'=>false,'error'=>'unknown_action']);
$req=['action'=>$a,'owner'=>$owner];
if($a==='login_begin') $req['phone']=(string)($input['phone']??'');
if($a==='login_code') $req['code']=(string)($input['code']??'');
if($a==='auto') $req['enabled']=($input['enabled']??false)===true;
$fp=@stream_socket_client('unix:///run/pnv-bale-manager/manager.sock',$errno,$errstr,2);
if(!$fp) bsmReply(['ok'=>false,'error'=>'manager_unavailable']);
stream_set_timeout($fp,80); fwrite($fp,json_encode($req)."\n"); $out=fgets($fp,65536); fclose($fp);
if(!$out) bsmReply(['ok'=>false,'error'=>'manager_timeout']);
$v=json_decode($out,true);
if(is_array($v)&&!empty($v['ok'])&&is_array($v['data']??null)){
    $current=baleLoadConfig();
    $v['data']['server_time']=time();
    $v['data']['api_health']=bsmHealthRead($current);
    $v['data']['ingest_key_configured']=!empty($current['ingest_secret']);
}
bsmReply(is_array($v)?$v:['ok'=>false,'error'=>'manager_invalid_response']);
