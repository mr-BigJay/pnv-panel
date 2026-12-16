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
if($a==='api_check'){
    $me=baleGetMe($c); $hook=baleApiRequest('getWebhookInfo',[],$c); $w=$hook['result']??[];
    bsmReply(['ok'=>true,'data'=>['enabled'=>!empty($c['enabled']),'token'=>!empty($c['bot_token']),'secret'=>!empty($c['ingest_secret']),'api'=>!empty($me['ok']),'username_match'=>strtolower(ltrim((string)($c['bot_username']??''),'@'))===strtolower((string)($me['result']['username']??'!')),'webhook'=>!empty($hook['ok']) && ($w['url']??'')==='https://panel.ticketin.ir/bale-webhook.php','pending'=>$w['pending_update_count']??null,'last_error_date'=>$w['last_error_date']??null,'admins'=>count(baleAdminChatIds($c))]]);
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
$v=json_decode($out,true); bsmReply(is_array($v)?$v:['ok'=>false,'error'=>'manager_invalid_response']);
