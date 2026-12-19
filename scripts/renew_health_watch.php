<?php
// Independent of the renewal worker. Dry-run unless explicitly enabled.
if(PHP_SAPI !== 'cli') exit(1);
require_once __DIR__.'/../xui_lib.php';
require_once __DIR__.'/../bale_lib.php';

$dir = xuiLocksDir();
$lock = fopen($dir.'/renew_health_watch.lock','c');
if(!$lock) exit(1);
if(!flock($lock, LOCK_EX | LOCK_NB)) exit(0);
$now = time();
$issues = [];
$path = $dir.'/renew_health.json';
$report = is_file($path) ? json_decode(file_get_contents($path), true) : [];
$summary = $report['summary'] ?? [];
if($now - (int)($report['checked_at'] ?? 0) > 300){
    $issues[] = 'بیش از ۵ دقیقه است که گزارش تازه‌ای از صف رزرو نداریم.';
}elseif(empty($report['ok'])){
    $issues[] = 'صف رزرو خطا یا مورد نیازمند بررسی دارد. بخش تمدیدها را ببینید.';
}
if(($summary['oldest_check_age'] ?? 0) > 900){
    $issues[] = 'فاصله بررسی یکی از رزروها از ۱۵ دقیقه گذشته است.';
}
if(is_file('/opt/pnv-direct-sms/inbox.php')){
    require_once '/opt/pnv-direct-sms/inbox.php';
    try{
        $phone = dsState(static fn($s) => [
            'paired'=>isset($s['device']),
            'contact'=>$s['last_contact'] ?: ($s['device']['issued_at'] ?? 0),
            'oldest'=>$s['health']['oldest'] ?? 0,
        ], false);
        if($phone['paired'] && $now - $phone['contact'] > 2700){
            $issues[] = 'بیش از ۴۵ دقیقه از آخرین ارتباط گوشی گذشته است.';
        }elseif($phone['paired'] && $phone['oldest'] && $now - $phone['oldest'] > 1800){
            $issues[] = 'یک پیامک بیش از ۳۰ دقیقه در صف ارسال گوشی مانده است.';
        }
    }catch(Throwable $e){
        $issues[] = 'خواندن وضعیت اتصال گوشی ناموفق بود.';
    }
}
echo json_encode(['issues'=>$issues], JSON_UNESCAPED_UNICODE).PHP_EOL;
if(getenv('PNV_HEALTH_BALE') !== '1') exit(0);
$config = baleLoadConfig();
if(empty($config['enabled']) || !baleAdminChatIds($config)) exit(1);
$state = $dir.'/renew_alerts.json';
$sent = is_file($state) ? json_decode(file_get_contents($state),true) : [];
$next = [];
$failed = false;
foreach(baleAdminChatIds($config) as $chat){
    foreach($issues as $issue){
        $key = hash('sha256',$chat.'|'.$issue);
        if($now - ($sent[$key] ?? 0) < 3600){
            $next[$key] = $sent[$key];
            continue;
        }
        $reply = baleSendMessage($chat, 'هشدار پنل · '.$issue, [], $config);
        if(!empty($reply['ok'])) $next[$key] = $now;
        else $failed = true;
    }
}
if(!file_put_contents($state.'.tmp',json_encode($next)) || !rename($state.'.tmp',$state)) exit(1);
exit($failed ? 1 : 0);
