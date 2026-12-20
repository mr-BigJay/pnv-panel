<?php
// Pure render test. Read only synthetic payment data.
function pnvAdminIsLoggedIn(){ return true; }
function pnvAdminUrl($path){ return '/admin/'.$path; }
function instantPayPath(){ return $GLOBALS['file']; }
function instantPayNormalizeItemAmountRial($record){return $record['amount']*10;}
$file = tempnam(sys_get_temp_dir(), 'pnvtest');
try {
    $day = new DateTimeImmutable('today', new DateTimeZone('Asia/Tehran'));
    $paid = ['status'=>'paid','paid_at'=>$day->getTimestamp(),'amount'=>43];
    file_put_contents($file, json_encode([
        ['matched_amount'=>1100]+$paid, $paid,
        ['status'=>'waiting']+$paid,
        ['paid_at'=>$day->modify('-1 second')->getTimestamp()]+$paid,
        ['paid_at'=>$day->modify('-30 days')->getTimestamp()]+$paid
    ]));
    ob_start();
    require __DIR__.'/../admin/panel-overview.php';
    $html = ob_get_clean();
    if (!str_contains($html,'امروز 1,530 ریال') || !str_contains($html,'دیروز 430 ریال')
        || substr_count($html,'data-value=') !== 30 || substr_count($html,'data-value="0"') !== 28) {
        throw new RuntimeException('Unexpected daily totals');
    }
    foreach (glob(__DIR__.'/../admin/*.php') as $path) {
        $code = file_get_contents($path);
        foreach (['panel.js','panel.css'] as $name) {
            if (substr_count($code,'</head>') !== substr_count($code,'/assets/admin/'.$name)) {
                throw new RuntimeException('Missing admin assets in '.basename($path));
            }
        }
    }
    echo "PASS admin templates and Tehran payment totals\n";
} finally { unlink($file); }
