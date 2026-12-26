<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require_once __DIR__.'/inbox.php';
require_once __DIR__.'/payment.php';
require_once '/var/www/html/date_lib.php';
$mode=$argv[1]??'';
if($mode==='run'){
    if(!dsState(static function(array &$s){
        foreach($s['messages'] as $m)if(($m['execution']['result']??'')==='clock_pending' && ($m['execution']['due_at']??PHP_INT_MAX)<=time())return true;
        return false;
    },false))exit;
    require_once '/var/www/html/instant_pay_lib.php';
    echo json_encode(dsPayClockRun(time()),JSON_THROW_ON_ERROR)."\n";
    exit;
}
if($mode!=='audit')exit("Use audit or run\n");
$totals=dsState(static function(array &$s){
    $profiles=dsPayProfiles($s);
    $counts=['retained_refah_sms'=>0,'old_format_errors'=>0,'likely_clock_1_to_120s'=>0,
        'over_120s'=>0,'other_or_unknown'=>0,'pending'=>0,'clock_review'=>0];
    $cutoff=time()-30*86400;
    foreach($s['messages'] as $m){
        if($m['saved_at']<$cutoff || $m['source']!=='sms'||!dsRefahHeader($m['body']))continue;
        $counts['retained_refah_sms']++;
        $result=$m['execution']['result']??'';
        if($result==='clock_pending')$counts['pending']++;
        if($result==='clock_review')$counts['clock_review']++;
        if($result!=='bank_format_or_account')continue;
        $counts['old_format_errors']++;
        $reference=min($m['received_at'],$m['saved_at']);
        $match=dsPayClockCandidate($profiles,$m['body'],$m['sender'],$reference);
        if(!$match)$counts['other_or_unknown']++;
        else $counts[$match['notice']['at']-$reference<=120?'likely_clock_1_to_120s':'over_120s']++;
    }
    return $counts;
},false);
echo json_encode($totals,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n";
