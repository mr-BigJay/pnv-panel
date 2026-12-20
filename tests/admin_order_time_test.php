<?php
require_once __DIR__.'/../admin/order_time.php';
foreach (['خرید','تمدید'] as $kind) {
    $rows = [];
    for ($i=0; $i<45; $i++) {
        $rows[]=['index'=>100+$i,'data'=>[4=>'۱۴۰۵/۰۹/۰۱',5=>sprintf('08:%02d',$i),8=>1900000000-$i,9=>$kind]];
    }
    pnvNewestOrders($rows);
    if (array_column($rows,'index')!==range(144,100)) throw new RuntimeException('wrong deposit order');
    if (array_map('count',array_chunk($rows,20))!==[20,20,5]) throw new RuntimeException('page sizes');
    if ($rows[20]['order_clock']['time']!=='08:24') throw new RuntimeException('page boundary');
}
$created = pnvOrderClock([8=>1700000000]);
if ($created['deposit'] || !str_contains(pnvOrderStamp($created),'ثبت درخواست')) throw new RuntimeException('fallback');
if (pnvOrderClock([4=>'1405/13/45',5=>'26:00'])['ts']!==0) throw new RuntimeException('invalid date');
if (pnvOrderClock([4=>'2026-12-20',5=>'08:15:21'])['time']!=='08:15:21') throw new RuntimeException('seconds');
echo "PASS admin deposit clock\n";
$link = 'https://vip3.example.org:2096/sub/Alpha42';
$buy = ['alice','alias',6=>'تایید شد',7=>$link,9=>'خرید'];
$lookup = pnvOrderNames([$buy]);
$lookup[1] = ['vip3.example.org|alpha42'=>['email'=>'panel<name>']];
foreach ([false,true] as $renew) {
    $html = pnvOrderIdentity($renew ? ['alice',$link] : $buy, $renew, $lookup);
    if (!str_contains($html,'panel&lt;name&gt;') || !str_contains($html,'vip3-Alpha42')) throw new RuntimeException('identity');
}
$lookup[1] = [];
if (!str_contains(pnvOrderIdentity(['alice',$link],true,$lookup),'alias')) throw new RuntimeException('local name');
if (str_contains(pnvOrderIdentity(['bob',$link],true,$lookup),'alias')) throw new RuntimeException('different user');
