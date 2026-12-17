<?php
declare(strict_types=1);
require_once '/opt/pnv-direct-sms/inbox.php';
require_once '/opt/pnv-direct-sms/payment.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function smsRespond(int $code,array $data): never {http_response_code($code);echo json_encode($data,JSON_UNESCAPED_UNICODE);exit;}
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')smsRespond(405,['ok'=>false,'error'=>'method_not_allowed']);
$key=(string)($_SERVER['HTTP_X_PNV_SMS_KEY']??'');
if(!preg_match('/^[a-f0-9]{64}$/D',$key))smsRespond(401,['ok'=>false,'error'=>'connection_key_missing_or_invalid']);
if(!str_starts_with(strtolower((string)($_SERVER['CONTENT_TYPE']??'')),'application/json'))smsRespond(415,['ok'=>false,'error'=>'json_required']);
$raw=file_get_contents('php://input',false,null,0,12001);
if($raw===false||strlen($raw)>12000)smsRespond(413,['ok'=>false,'error'=>'payload_too_large']);
$p=json_decode($raw,true);
if(!is_array($p))smsRespond(400,['ok'=>false,'error'=>'invalid_payload']);
try{
    [$code,$data]=dsState(function(array &$s)use($key,$p){return dsAccept($s,$key,$p,time());});
    if($code===401)$data['error']='connection_key_not_paired';
    if($code===200&&($data['status']??'')==='feed'){
        $profiles=dsState(fn(array &$s)=>dsAuth($s,$key)?dsPayProfiles($s):null,false);
        if($profiles===null)smsRespond(401,['ok'=>false,'error'=>'connection_key_not_paired']);
        require_once '/var/www/html/instant_pay_lib.php';
        $data=dsPayBuildVerifiedFeed($data,dsOrderSnapshot(),time(),$profiles['postbank'],xuiLoadPayments(),'xuiRenewProvisionStoreRead','xuiPaymentRowProvisionKey',instantPayMatchGraceSeconds(),$profiles);
    }
    $data=dsPayDispatch($key,$p,$code,$data);
    smsRespond($code,$data);
}catch(Throwable $e){error_log('direct-sms-inbox: storage error');smsRespond(503,['ok'=>false,'error'=>'storage_unavailable']);}
