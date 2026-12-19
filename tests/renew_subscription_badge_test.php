<?php
$dir = sys_get_temp_dir().'/pnv_badge_'.bin2hex(random_bytes(5));
mkdir($dir,0700);
putenv('PNV_RENEW_RESERVE_PATH='.$dir.'/queue.json');
putenv('PNV_PAYMENTS_CSV_PATH='.$dir.'/payments.csv');
session_save_path($dir);
session_start();
$_SESSION['user']='badge-test';
session_write_close();
$csv=fopen($dir.'/payments.csv','w');
$rows=[];
foreach(['one','two','three'] as $name){
    $link='https://vip4.boozhaan.ir/sub/'.$name;
    fputcsv($csv,['badge-test',$name,'plan','t','','','تایید شد',$link,time(),'خرید'],',','"','');
    $rows[]=['username'=>$name==='two'?'other':'badge-test','sub_link'=>str_replace('/sub/',':2096/sub/',$link),
        'plan_text'=>'<next>','status'=>$name==='three'?'activated':'reserved'];
}
fclose($csv);
file_put_contents($dir.'/queue.json',json_encode($rows));
ob_start();
require __DIR__.'/../subscriptions.php';
$html=ob_get_clean();
session_write_close();
foreach(glob($dir.'/*') as $file)unlink($file);
rmdir($dir);
if(substr_count($html,'class="reserveTag"')!==1 || !str_contains($html,'&lt;next&gt;')
    || !preg_match('~data-link="[^"]*/sub/one"[^>]*>(?:(?!</article>).)*class="reserveTag"~s',$html)){
    throw new RuntimeException('Reservation badge must match both owner and active queue');
}
echo "PASS only the correct card shows a pending reservation\n";
