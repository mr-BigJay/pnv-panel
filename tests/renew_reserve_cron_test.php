<?php

/**
 * Cron queue idempotency (isolated paths, mocked XUI).
 * php tests/renew_reserve_cron_test.php
 */

$fail = 0;

function cronTestAssert($name, $cond){
    global $fail;

    if($cond){
        echo "OK  {$name}\n";
    }
    else{
        echo "FAIL {$name}\n";
        $fail++;
    }
}

$tmp = sys_get_temp_dir() . '/pnv_renew_cron_' . getmypid();
@mkdir($tmp . '/locks', 0777, true);
putenv('PNV_RENEW_RESERVE_PATH=' . $tmp . '/renew_reservations.json');
putenv('PNV_LOCKS_DIR=' . $tmp . '/locks');
putenv('PNV_XUI_CONFIG_PATH=' . $tmp . '/xui.json');
putenv('PNV_PLANS_CATALOG_PATH=' . $tmp . '/plans.json');

file_put_contents($tmp . '/xui.json', json_encode([
    'enabled' => true,
    'sub_port' => 2096,
    'renew_server_ids' => ['vip4'],
    'servers' => [[
        'id' => 'vip4',
        'host' => 'vip4.example.com',
        'inbound_id' => 1,
        'base_url' => 'https://example.test/',
        'api_token' => 't',
    ]],
], JSON_UNESCAPED_UNICODE));
file_put_contents($tmp . '/plans.json', '[]');

require_once __DIR__ . '/../renew_reserve_lib.php';
require_once __DIR__ . '/../xui_lib.php';

$link = 'https://vip4.example.com:2096/sub/abc1234567890ab';
$anchorMs = 1700000000000;
$applyCalls = 0;

$GLOBALS['xuiTestRenewRuntimeState'] = [
    'ambiguous' => false,
    'time_unlimited' => false,
    'should_activate_now' => true,
    'volume_exhausted' => true,
];
$GLOBALS['xuiTestRenewLookupClient'] = static function($srv, $subId) use ($anchorMs){
    return [
        'status' => 'found',
        'client' => [
            'email' => 'cron_test',
            'subId' => $subId,
            'id' => 'client-1',
            '_inbound_id' => 1,
            'totalGB' => xuiGbToBytes(50),
            'expiryTime' => $anchorMs + (86400000 * 30),
        ],
    ];
};
$GLOBALS['xuiTestApplyRenewPlanAbsolute'] = static function() use (&$applyCalls){
    $applyCalls++;

    return ['ok' => true, 'method' => 'mock_absolute'];
};

file_put_contents(getenv('PNV_RENEW_RESERVE_PATH'), json_encode([[
    'id' => 'rsv_cron1',
    'status' => 'reserved',
    'username' => 'tester',
    'sub_id' => 'abc1234567890ab',
    'sub_link' => $link,
    'server_host' => 'vip4.example.com',
    'server_id' => 'vip4',
    'plan_gb' => 50,
    'plan_days' => 30,
    'queue_key' => renewReserveQueueKey('tester', 'vip4.example.com', 'abc1234567890ab'),
    'reserved_at' => time() - 60,
    'activation_anchor_ms' => $anchorMs,
]], JSON_UNESCAPED_UNICODE));

$s1 = renewReserveProcessQueue(5);
cronTestAssert('process queue activates once', ($s1['activated'] ?? 0) === 1 && $applyCalls === 1);
$after = renewReserveLoad();
cronTestAssert('status becomes activated', ($after[0]['status'] ?? '') === 'activated');

$s2 = renewReserveProcessQueue(5);
cronTestAssert('second queue pass does not re-apply', ($s2['activated'] ?? 0) === 0 && $applyCalls === 1);

cronTestAssert('cron script exists', is_file(__DIR__ . '/../scripts/renew_reserve_cron.php'));
cronTestAssert('inspect script exists', is_file(__DIR__ . '/../scripts/renew_reserve_inspect.php'));

// A temporary outage after a verified reset must not replay the POST.
$originalLookup = $GLOBALS['xuiTestRenewLookupClient'];
$lookupCount = 0;
$GLOBALS['xuiTestRenewLookupClient'] = static function($server,$subId) use (&$lookupCount,$originalLookup){
    if(++$lookupCount === 2) return ['status'=>'api_error'];
    return $originalLookup($server,$subId);
};
$GLOBALS['xuiTestApplyRenewPlanAbsolute'] = static function() use (&$applyCalls){
    $applyCalls++;
    return ['ok'=>true, 'traffic_reset_verified'=>true,'verified_used_bytes'=>0];
};
renewReserveSave([array_merge($after[0],['id'=>'recovery','status'=>'reserved'])]);
$first = renewReserveProcessQueue();
cronTestAssert('outage holds verified operation', $first['failed']===1 && renewReserveLoad()[0]['status']==='activating');
$GLOBALS['renewReserveTestNow'] = time()+300;
$retry = renewReserveProcessQueue();
cronTestAssert('verified reset finalized without second write', $retry['activated']===1 && $applyCalls===2);
unset($GLOBALS['renewReserveTestNow']);
$rows = [];
for($i=0; $i<45; $i++){
    $rows[] = array_merge($after[0], ['id'=>'q'.$i, 'queue_key'=>'q'.$i, 'sub_id'=>'sub'.$i,
        'status'=>'reserved','last_check_at'=>0,'reserved_at'=>time()-100+$i]);
}
renewReserveSave($rows);
$GLOBALS['xuiTestRenewRuntimeState'] = ['ambiguous'=>false,'should_activate_now'=>false];
for($i=0;$i<3;$i++){
    $GLOBALS['renewReserveTestNow'] = time() + $i*60;
    $report = renewReserveProcessQueue(20);
    cronTestAssert('20 checks per pass', $report['processed']===20 && $report['unchecked']===25);
}
cronTestAssert('45 queues checked within three runs', !array_filter(renewReserveLoad(),fn($r)=>empty($r['last_check_at'])));
cronTestAssert('host and port normalization, case-sensitive subscription',
    renewReserveForLink('https://VIP4.example.com:2096/sub/Abc/') === renewReserveForLink('https://vip4.example.com/sub/Abc')
    && renewReserveForLink('https://vip4.example.com/sub/ABC') !== renewReserveForLink('https://vip4.example.com/sub/Abc'));
$lock = renewReserveClientLock('vip4.example.com','sub0');
cronTestAssert('shared subscription lock', (renewReserveActivateOne($rows[0])['reason'] ?? '') === 'client_locked');
fclose($lock);
file_put_contents(getenv('PNV_RENEW_RESERVE_PATH'), '{');
cronTestAssert('corrupt storage is not a successful empty run', renewReserveProcessQueue()['failed']===1);

unset(
    $GLOBALS['xuiTestRenewRuntimeState'],
    $GLOBALS['xuiTestRenewLookupClient'],
    $GLOBALS['xuiTestApplyRenewPlanAbsolute']
);

if($fail > 0){
    fwrite(STDERR, "\n{$fail} cron test(s) failed\n");
    exit(1);
}

echo "All renew reserve cron tests passed\n";
