<?php
require_once dirname(__DIR__).'/support_lib.php';
require_once dirname(__DIR__).'/support_live.php';
function chatCheck($ok){ if(!$ok)throw new RuntimeException('support test failed at '.debug_backtrace()[0]['line']); }
$file=tempnam(sys_get_temp_dir(),'chat-test-');
try{
    file_put_contents($file,'[]');
    $tickets=chatRead($file);
    $one=['id'=>str_repeat('a',32),'text'=>'یک'];
    $two=['id'=>str_repeat('b',32),'text'=>'دو','reply_to'=>$one['id']];
    chatCheck(chatChange($tickets,'demo',false,'send',$one,[])[0]);
    chatCheck(!chatChange($tickets,'demo',false,'send',$one,[])[0]);
    chatCheck(chatChange($tickets,'demo',true,'send',$two,[])[0]);
    chatCheck(count($tickets[0]['messages'])===2);
    foreach([['other',false,'send',$two],['demo',false,'edit',$two],['demo',false,'delete',$two]] as $v){
        try{chatChange($tickets,...array_merge($v,[[]]));throw new RuntimeException('permission');}catch(DomainException $e){}
    }
    chatCheck(chatChange($tickets,'demo',true,'seen',$one,[])[0]);
    chatCheck($tickets[0]['messages'][0]['seen_by_admin']);
    $one['text']='edited';
    chatChange($tickets,'demo',false,'edit',$one,[]);
    chatCheck($tickets[0]['messages'][1]['reply_to']['text']==='edited');
    chatChange($tickets,'demo',false,'delete',$one,[]);
    chatCheck($tickets[0]['messages'][0]['reply_to']['text']==='پیام حذف شد');
    chatCommit($file,$tickets);
    chatCheck(chatRead($file)===$tickets);
    file_put_contents($file,'{');
    try{chatRead($file);throw new RuntimeException('invalid data accepted');}catch(JsonException $e){}
    chatCheck(file_get_contents($file)==='{');
}finally{unlink($file);}
echo "Support API tests passed\n";
