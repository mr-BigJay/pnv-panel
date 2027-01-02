<?php
require_once dirname(__DIR__).'/quota_lib.php';
function qAssert($ok,$label){if(!$ok)throw new RuntimeException($label);}
$dir=sys_get_temp_dir().'/pnv-quota-'.bin2hex(random_bytes(6));
mkdir($dir,0700);
putenv("PNV_LOCKS_DIR=$dir");
putenv("PNV_PAYMENTS_CSV_PATH=$dir/p.csv");
putenv("PNV_XUI_CONFIG_PATH=$dir/config.json");
file_put_contents("$dir/config.json",json_encode(['servers'=>[['host'=>'vip.boozhaan.ir','id'=>'test','base_url'=>'https://example.invalid/']]]));
$url='https://vip.boozhaan.ir:2096/sub/abc123';
file_put_contents("$dir/p.csv","demo,name,,,,,تایید شد,$url,1,خرید\ndemo,$url,,,,,تایید شد,,2,تمدید\n");
$gb=1073741824;
foreach(['admin/quota.php','admin/index.php'] as $path)token_get_all(file_get_contents(dirname(__DIR__).'/'.$path),TOKEN_PARSE);
$expiry=0;
$uuid='test-uuid';
$limit=50*$gb;$used=20*$gb;$posts=0;$fail=false;
$GLOBALS['xuiTestApiRequest']=function($s,$method,$path,$data)use(&$expiry,&$uuid,&$limit,&$used,&$posts,&$fail){
    $client=['id'=>$uuid,'email'=>'sample','enable'=>true,'subId'=>'abc123','expiryTime'=>$expiry,'reset'=>2,'totalGB'=>$limit];
    if($method==='GET' && str_ends_with($path,'/list'))return ['success'=>true,'obj'=>[['id'=>1,
        'settings'=>['clients'=>[$client]],'clientStats'=>[['email'=>'sample','up'=>0,'down'=>$used,'total'=>$limit,'expiryTime'=>$expiry,'enable'=>true]]]]];
    if($method==='GET')return ['success'=>true,'obj'=>['client'=>$client]];
    qAssert($path==='/panel/api/clients/update/sample' && $data['reset']===2 && $data['expiryTime']===$expiry,'unexpected change');
    ++$posts;
    $limit=$data['totalGB'];
    if($fail)throw new RuntimeException('lost reply');
    return ['success'=>true];
};
function qRun($op){return quotaAction($op,quotaRead()['id']??'',50,'left');}
try{
    qAssert(quotaCut(0,0,50,'left')===0 && quotaCut(5000,5000,50,'left')===0,'limits');
    qAssert(quotaCut(10*$gb+1,0,50,'left')===5*$gb,'round');
    qRun('preview');$preview=qRun('step');
    qAssert(count($preview['rows'])===1 && $posts===0 && current($preview['rows'])['delta']===15*$gb,'preview');
    qRun('apply');qRun('step');
    qAssert($limit===35*$gb && $posts===1,'apply');
    $used+=5*$gb;$limit+=10*$gb;
    qRun('restore');qRun('step');
    qAssert($limit===60*$gb && $used===25*$gb && $posts===2,'restore after renewal');
    try{qRun('restore');throw new Exception('duplicate');}catch(RuntimeException $e){qAssert($e->getMessage()==='stale','repeat');}
    qRun('preview');qRun('step');qRun('apply');$fail=true;
    try{qRun('step');}catch(RuntimeException $e){qAssert($e->getMessage()==='lost reply','simulate lost reply');}
    $fail=false;qRun('step');qRun('verify');
    qAssert($posts===3 && current(quotaRead()['rows'])['state']==='applied','reconcile');
    qRun('restore');qRun('step');
    qAssert($limit===60*$gb && $posts===4,'exact recovery');
    qRun('preview');qRun('step');qRun('apply');$used+=3*$gb;qRun('step');
    qAssert($limit===44*$gb,'recalculate on current balance');
    $uuid='replacement';
    qRun('restore');$job=qRun('step');
    qAssert($posts===5 && current($job['rows'])['state']==='blocked','changed identity');
    $uuid='test-uuid';qRun('restore');qRun('step');
    qAssert($limit===60*$gb && $posts===6,'resume blocked');
    $expiry=(time()+20*86400)*1000;
    $limit=100*$gb;$used=20*$gb;
    qRun('preview');qRun('step');qRun('apply');$frozen=qRun('step');
    qAssert($limit-$used===40*$gb && current($frozen['rows'])['delta']===40*$gb,'freeze half of 80');
    $frozen['at']-=10*86400;
    foreach($frozen['rows'] as $key=>$row)$frozen['rows'][$key]['applied_at']-=10*86400;
    quotaSave($frozen);
    $used+=15*$gb;
    qRun('restore');qRun('step');
    qAssert($limit-$used===65*$gb && $posts===8,'return original 40 after ten days');
    $limit=80*$gb;$used=70*$gb+1;
    qRun('preview');$low=qRun('step');
    qAssert(current($low['rows'])['state']==='below_min' && current($low['rows'])['delta']===0,'one byte below 10 GiB');
    $used=70*$gb;
    qRun('preview');$min=qRun('step');
    qAssert(current($min['rows'])['delta']===5*$gb,'10 GiB inclusive');
    qRun('apply');++$used;$skip=qRun('step');
    qAssert(current($skip['rows'])['state']==='below_min' && $posts===8,'balance fell after preview');
    $used=70*$gb;
    qRun('preview');qRun('step');qRun('apply');qRun('step');
    qAssert($limit-$used===5*$gb,'freeze exactly at threshold');
    $used+=$gb;qRun('restore');qRun('step');
    qAssert($limit-$used===9*$gb && $posts===10,'release even below minimum');
    echo "QUOTA TEST OK\n";
}finally{foreach(glob("$dir/*") as $f)unlink($f);rmdir($dir);}
