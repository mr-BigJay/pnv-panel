<?php
require_once dirname(__DIR__).'/quota_lib.php';
function expectAudit($ok,$message){if(!$ok)throw new RuntimeException($message);}
$dir=sys_get_temp_dir().'/quota-audit-'.bin2hex(random_bytes(5));
mkdir($dir,0700);
putenv("PNV_LOCKS_DIR=$dir");
putenv("PNV_PAYMENTS_CSV_PATH=$dir/payments.csv");
putenv("PNV_XUI_CONFIG_PATH=$dir/config.json");
file_put_contents("$dir/config.json",json_encode(['servers'=>[['host'=>'vip.example.org','id'=>'test','base_url'=>'https://example.invalid']]]));
$csv='';
foreach(['direct','conflict','missing','duplicate','bad','conflict','expired','disabled','empty','free','offline'] as $i=>$sub){
    $host=$sub==='offline'?'other.example.org':'vip.example.org';
    $csv.="user$i,name,,,,,تایید شد,https://$host/sub/$sub,1,خرید\n";
}
file_put_contents("$dir/payments.csv",$csv);
$gb=1073741824;
$limit=80*$gb;$posts=0;
$GLOBALS['xuiTestApiRequest']=function($s,$method,$path,$body)use(&$limit,&$posts,$gb){
    $c=['subId'=>'direct','email'=>'demo','id'=>'uuid-a','totalGB'=>$limit,'enable'=>true,'expiryTime'=>0];
    if($method==='POST'){
        expectAudit($path==='/panel/api/clients/update/demo','unexpected write');
        $limit=$body['totalGB'];$posts++;
        return ['success'=>true];
    }
    if($path==='/panel/api/inbounds/list'){
        $stats=[];
        foreach(['expired','disabled','empty','free'] as $id){
            $stats[]=['subId'=>$id,'email'=>$id,'uuid'=>'uuid-'.$id,'total'=>$id==='free'?0:20*$gb,'up'=>0,'down'=>$id==='empty'?20*$gb:0,'enable'=>$id!=='disabled','expiryTime'=>$id==='expired'?1000:0];
        }
        return ['success'=>true,'obj'=>[['id'=>1,'clientStats'=>$stats]]];
    }
    if(str_starts_with($path,'/panel/api/clients/list')){
        $d=array_replace($c,['subId'=>'duplicate']);
        return ['success'=>true,'obj'=>[$c,$d,$d,array_replace($c,['subId'=>'bad'])]];
    }
    if(str_contains($path,'/traffic/'))return ['success'=>true,'obj'=>['email'=>'demo','subId'=>'direct','total'=>$limit,'up'=>0,'down'=>20*$gb,'expiryTime'=>0]];
    if(str_contains($path,'/get/'))return ['success'=>true,'obj'=>['client'=>$c]];
    throw new RuntimeException($path);
};
function auditRun($op){
    $j=quotaAction($op,quotaRead()['id']??'',50,'left');
    for($i=0;$i<20 && in_array($j['phase'],['scanning','applying','restoring']);$i++)$j=quotaAction('step',$j['id'],50,'left');
    return $j;
}
try{
    $job=auditRun('preview');
    $counts=array_count_values(array_column($job['rows'],'state'));
    foreach(['ready','conflict','missing','duplicate','mismatch','expired','disabled','exhausted','unlimited','unconfigured'] as $state)
        expectAudit(($counts[$state]??0)===1,$state.json_encode($counts));
    foreach($job['rows'] as $r)if($r['state']==='conflict')expectAudit($r['users']===['user1','user5'],'owners');
    expectAudit($posts===0,'preview must not write');
    auditRun('apply');expectAudit($posts===1 && $limit===50*$gb,'direct apply');
    auditRun('restore');expectAudit($posts===2 && $limit===80*$gb,'direct restore');
    echo "QUOTA AUDIT OK\n";
}finally{foreach(glob("$dir/*") as $f)unlink($f);rmdir($dir);}
