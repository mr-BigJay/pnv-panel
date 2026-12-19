<?php

/**
 * Reserved renew activation worker.
 *
 * Suggested cron (every minute):
 * * * * * * php /path/to/pnv-panel/scripts/renew_reserve_cron.php >> /var/log/pnv-renew-reserve.log 2>&1
 *
 * Rollback: disable/remove cron entry; reservations remain in db/renew_reservations.json.
 */

if(PHP_SAPI !== 'cli') exit(1);
require_once __DIR__ . '/../xui_lib.php';
require_once __DIR__ . '/../renew_reserve_lib.php';

$lockDir = function_exists('xuiLocksDir') ? xuiLocksDir() : (__DIR__ . '/../db/locks');
$lockPath = rtrim($lockDir, '/') . '/renew_reserve_cron.lock';
$fp = fopen($lockPath, 'c');

if(!$fp){
    fwrite(STDERR, "Cannot open worker lock\n");
    exit(1);
}
if(!flock($fp, LOCK_EX | LOCK_NB)){
    if(is_resource($fp)){
        fclose($fp);
    }

    fwrite(STDERR, "renew_reserve_cron: another worker is running\n");
    exit(0);
}

try{
    $limit = intval(getenv('PNV_RENEW_RESERVE_BATCH') ?: 20);
    $summary = renewReserveProcessQueue($limit);
    $health = $lockDir . '/renew_health.json';
    $prev = is_file($health) ? json_decode(file_get_contents($health), true) : [];
    $ok = !$summary['failed'] && empty($summary['manual_review']);
    $report = [
        'ok' => $ok, 'at' => date('c'), 'checked_at' => time(),
        'last_success' => $ok ? time() : intval($prev['last_success'] ?? 0),
        'summary' => $summary,
    ];
    $json = json_encode($report, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    if(file_put_contents($health.'.tmp', $json) !== strlen($json) || !rename($health.'.tmp', $health)){
        throw new RuntimeException('Cannot persist worker health');
    }
    echo $json . PHP_EOL;
}
finally{
    flock($fp, LOCK_UN);
    fclose($fp);
}
exit($ok ? 0 : 1);
