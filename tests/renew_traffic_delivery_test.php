<?php
/** Absolute renew delivery regression. All API requests are mocked. */
require_once __DIR__ . '/../xui_lib.php';

$fail = 0;
function deliveryAssert($name, $ok){
    global $fail;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n";
    if(!$ok){ $fail++; }
}

$server = ['id'=>'mock', 'inbound_id'=>3, 'base_url'=>'https://invalid.example'];
$client = ['email'=>'test@example.invalid','id'=>'test-uuid','subId'=>'testSub','_inbound_id'=>3,'reset'=>1];
$anchor = 1700000000000;
$quota = xuiGbToBytes(20);
$traffic = ['email'=>$client['email'],'uuid'=>$client['id'],'subId'=>$client['subId'],
    'total'=>$quota,'expiryTime'=>$anchor+30*86400000,'up'=>0,'down'=>$quota,'enable'=>false];
$good = array_merge($traffic, ['down'=>1024,'enable'=>true]);

$run = static function($before, $after, $resetReply, $legacy = false, $updateReply = null)
    use($server,$client,$anchor){
    $calls = [];
    $gets = 0;
    $GLOBALS['xuiTestApiRequest'] = static function($s,$m,$path,$body)
        use(&$calls,&$gets,$before,$after,$resetReply,$legacy,$updateReply){
        $calls[] = [$m,$path,$body];
        if(strpos($path,'/panel/api/clients/update/')===0){
            return $updateReply ?? ['success'=>true,'http'=>200];
        }
        if(strpos($path,'/panel/api/clients/traffic/')===0){
            if($legacy){ return ['success'=>false,'http'=>404]; }
            return ['success'=>true,'http'=>200,'obj'=>++$gets===1?$before:$after];
        }
        if(strpos($path,'/panel/api/inbounds/getClientTraffics/')===0){
            return ['success'=>true,'http'=>200,'obj'=>++$gets===1?$before:$after];
        }
        if(strpos($path,'/panel/api/clients/resetTraffic/')===0){
            return $legacy ? ['success'=>false,'http'=>404] : $resetReply;
        }
        if(strpos($path,'/panel/api/inbounds/3/resetClientTraffic/')===0){
            return $resetReply;
        }
        return ['success'=>false,'http'=>500];
    };
    $out = xuiApplyRenewPlanWithReset($server,$client,20,30,$anchor);
    unset($GLOBALS['xuiTestApiRequest']);
    return [$out,$calls];
};

$success = ['success'=>true,'http'=>200];
[$r,$calls] = $run($traffic,$good,$success);
deliveryAssert('same-size exhausted renewal actually resets and enables',
    !empty($r['ok']) && !empty($r['traffic_reset_verified']) && ($r['verified_used_bytes']??0)===1024);
deliveryAssert('update, read, one reset, read in order',
    array_column($calls,0)===['POST','GET','POST','GET']
    && strpos($calls[2][1],'/clients/resetTraffic/')!==false);
deliveryAssert('absolute update does not schedule daily quota reset', ($calls[0][2]['reset']??null)===0);
deliveryAssert('reset proof comes from traffic counters', !xuiRenewVerifyAbsolutePlan($traffic,20,30,$anchor));
[$r,$calls] = $run($traffic,$traffic,$success);
deliveryAssert('false-success API cannot confirm exhausted and disabled service',
    empty($r['ok']) && ($r['code']??'')==='ambiguous_provision');
[$r,$calls] = $run($traffic,array_merge($good,['enable'=>false]),$success);
deliveryAssert('zero or low counters with disabled service are insufficient', empty($r['ok']));
$missing = $good; unset($missing['up'],$missing['down']);
[$r,$calls] = $run($traffic,$missing,$success);
deliveryAssert('missing traffic is not zero usage', empty($r['ok']));
[$r,$calls] = $run(array_merge($traffic,['expiryTime'=>0]),$good,$success);
deliveryAssert('wrong expiry stops before reset', empty($r['ok']) && count($calls)===2);
[$r,$calls] = $run(array_merge($traffic,['email'=>'another@example.invalid']),$good,$success);
deliveryAssert('wrong client stops before reset', empty($r['ok']) && count($calls)===2);
[$r,$calls] = $run($traffic,$good,['success'=>false,'http'=>0]);
deliveryAssert('reset timeout is ambiguous and never replayed', empty($r['ok'])
    && ($r['code']??'')==='ambiguous_provision' && count($calls)===3);
[$r,$calls] = $run($traffic,$good,['success'=>false,'http'=>200]);
deliveryAssert('reset success:false is ambiguous and never replayed', empty($r['ok']) && count($calls)===3);
[$r,$calls] = $run($traffic,$good,$success,false,['success'=>false,'http'=>500]);
deliveryAssert('update timeout/5xx never resets or replays', empty($r['ok'])
    && ($r['code']??'')==='ambiguous_provision' && count($calls)===1);
[$r,$calls] = $run($traffic,$good,$success,true);
deliveryAssert('definite unsupported modern routes allow legacy reset/traffic', !empty($r['ok'])
    && count($calls)===7 && strpos($calls[4][1],'/inbounds/3/resetClientTraffic/')!==false);
deliveryAssert('incremental payload keeps reset policy independent of absolute renewal',
    !xuiRenewVerifyAbsolutePlan(array_merge($good,['down'=>$quota]),20,30,$anchor));
if($fail){ exit(1); }
echo "All absolute renewal delivery tests passed\n";
