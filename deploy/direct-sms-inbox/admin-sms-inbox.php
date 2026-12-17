<?php
declare(strict_types=1);
require_once __DIR__.'/auth.php';
pnvAdminRequireAuth();
require_once __DIR__.'/admin_nav.php';
require_once '/opt/pnv-direct-sms/inbox.php';
require_once '/opt/pnv-direct-sms/payment.php';
header('Cache-Control: no-store');
if(empty($_SESSION['direct_sms_csrf']))$_SESSION['direct_sms_csrf']=bin2hex(random_bytes(32));
$csrf=$_SESSION['direct_sms_csrf'];$token=null;$notice='';$error='';
$tab=in_array($_GET['tab']??'', ['inbox','device','guide'],true)?$_GET['tab']:'inbox';
function dsE($v): string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function dsDate($v): string{return (int)$v>0?(new DateTimeImmutable('@'.(int)$v))->setTimezone(new DateTimeZone('Asia/Tehran'))->format('Y/m/d H:i:s'):'—';}
try{
    if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
        if(!hash_equals($csrf,(string)($_POST['csrf']??''))){http_response_code(403);exit('CSRF');}
        $tab='device';
        if(isset($_POST['save_payment_policy'])){
            $manual=isset($_POST['manual_payment']);$auto=isset($_POST['auto_payment']);
            if(($manual||$auto)&&!isset($_POST['verified_legacy_off']))throw new InvalidArgumentException('legacy_sources');
            dsState(function(array &$s)use($manual,$auto){dsPaySavePolicy($s,(string)($_POST['bank_account']??''),(string)($_POST['bank_card']??''),$manual,$auto,time());});
            $notice='تنظیمات پردازش مستقیم ذخیره شد.';
        }elseif(isset($_POST['delete_bank'])){
            $id=(string)($_POST['bank_id']??'');
            dsState(function(array &$s)use($id){
                if(!preg_match('/^[a-f0-9]{16}$/D',$id)||!isset($s['bank_profiles'][$id]))throw new InvalidArgumentException('unknown_bank');
                unset($s['bank_profiles'][$id]);
            });
            $notice='حساب بانکی حذف شد؛ تاریخچه و ثبت عملیات قبلی حفظ شد.';
        }elseif(isset($_POST['save_bank'])){
            $manual=isset($_POST['bank_manual']);$auto=isset($_POST['bank_auto']);
            if(($manual||$auto)&&!isset($_POST['bank_verified']))throw new InvalidArgumentException('legacy_sources');
            dsState(function(array &$s)use($manual,$auto){
                dsPaySaveBank($s,(string)($_POST['bank_id']??''),(string)($_POST['bank_name']??''),(string)($_POST['bank_sender']??''),(string)($_POST['extra_account']??''),(string)($_POST['extra_card']??''),(string)($_POST['bank_format']??''),$manual,$auto,(string)($_POST['bank_sample']??''),time());
            });
            $notice='حساب بانکی و تنظیمات مستقل آن ذخیره شد.';
        }elseif(isset($_POST['pair'])){
            $token=dsState(function(array &$s){return dsPair($s,time());});
            $notice='کلید جدید صادر شد. آن را فقط در BankRelay Direct وارد کنید؛ کلید قبلی از اعتبار خارج شده است.';
        }elseif(isset($_POST['revoke'])){
            dsState(function(array &$s){$s['device']=null;});$notice='اتصال گوشی لغو شد.';
        }
    }
    $snapshot=dsState(function(array &$s){return $s;},false);
}catch(InvalidArgumentException $e){$snapshot=dsState(fn(array &$s)=>$s,false);$error=match($e->getMessage()){
    'sample_not_compatible'=>'قالب نمونه پیامک با حساب و فرمت ساختاریافته سازگار نیست؛ حساب را ابتدا در حالت فقط دریافت ثبت کنید.',
    'duplicate_bank_destination'=>'این شماره حساب یا کارت قبلاً ثبت شده است.',
    'review_only_bank'=>'برای بانک در حالت فقط دریافت، پردازش مالی فعال نمی‌شود.',
    'bank_limit'=>'حداکثر ۲۰ حساب اضافی قابل ثبت است.',
    'unknown_bank'=>'حساب موردنظر پیدا نشد.',
    'invalid_bank_profile'=>'نام، فرستنده، شماره حساب و شماره کارت معتبر لازم است.',
    default=>'شماره حساب و کارت معتبر و تأیید توقف مسیرهای قبلی لازم است.'
};}catch(Throwable $e){$snapshot=dsInitial();$error='ذخیره‌ساز صندوق در دسترس نیست؛ وضعیت نصب را بررسی کنید.';}
$policy=dsPayPolicy($snapshot);
$profiles=dsPayProfiles($snapshot);
$autoCount=count(array_filter($profiles,fn($p)=>!empty($p['auto'])));
$manualCount=count(array_filter($profiles,fn($p)=>!empty($p['manual'])));
$extraBanks=array_filter($profiles,fn($p)=>$p['id']!=='postbank');
$allowedSenders=array_unique(array_column($profiles,'sender'));
$now=time();$messages=array_reverse(array_values(array_filter($snapshot['messages'],fn($m)=>(int)$m['saved_at']>=$now-30*86400)));
$device=$snapshot['device']!==null;$online=$device&&$snapshot['last_contact']>0&&$now-$snapshot['last_contact']<=25*60;
$orders=[];$orderRead=false;
try{
    // Use existing read-only load and amount normalizer, never approval/match routines.
    require_once dirname(__DIR__).'/instant_pay_lib.php';
    $orders=instantPayLoad();$orderRead=true;
}catch(Throwable $e){}
function dsCandidates(array $orders,array $m): array {
    $out=[];if($m['amount']===null)return $out;
    foreach($orders as $o){
        if(!is_array($o)||empty($o['id'])||!in_array($o['status']??'',['waiting','expired','paid','payment_received','processing','payment_received_provision_failed'],true))continue;
        if(instantPayNormalizeItemAmountRial($o)!==(int)$m['amount'])continue;
        $created=(int)($o['created_at']??0);
        if($created<=0||$created>$m['received_at']||$m['received_at']-$created>86400)continue;
        $out[]=$o;
    }
    return $out;
}
?>
<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>واریزهای بانکی — SMS Direct</title>
<style>
*{box-sizing:border-box}body{margin:0;padding:16px;background:#0e1726;color:#e5edf8;font:14px/1.8 Tahoma,Arial,sans-serif}main{max-width:1180px;margin:12px auto}.ds-head{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin:15px 0}.ds-head h1{font-size:23px;margin:0}.muted{color:#a7b6cb;font-size:13px}.ds-tabs{display:flex;overflow-x:auto;gap:6px;padding:5px;border:1px solid #2c3d56;background:#131f32;border-radius:12px;margin:0 0 16px}.ds-tabs a{flex:1;white-space:nowrap;text-align:center;padding:11px 16px;text-decoration:none;color:#b9c9de;border-radius:8px}.ds-tabs a.active{background:#1d3960;color:#eaf3ff}.grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}.card{background:#182539;border:1px solid #304159;border-radius:13px;padding:16px;min-width:0;margin-bottom:12px}.grid .card{margin-bottom:0}.card h2{font-size:16px;margin:0 0 10px}.big{font-size:22px;font-weight:bold}.good{color:#86efac}.warn{color:#fcd34d}.bad{color:#fca5a5}.pill{display:inline-block;background:#0f1b2b;border:1px solid #35455c;border-radius:7px;padding:2px 9px;font-size:12px}.actions{display:flex;gap:8px;flex-wrap:wrap;margin:12px 0}.btn,button{display:inline-block;min-height:44px;padding:10px 15px;border:1px solid #405674;border-radius:9px;background:#263a54;color:#f1f5f9;text-decoration:none;font:inherit;cursor:pointer}.primary{background:#1d4ed8;border-color:#4278e7}.danger{background:#482a35;border-color:#6b4050}.notice{padding:12px 15px;border-radius:10px;background:#173d35;margin:10px 0}.notice.error{background:#422b35}.ds-list{display:grid;gap:10px}.message{border:1px solid #304159;border-radius:12px;background:#111f32;padding:15px}.msghead{display:flex;justify-content:space-between;gap:10px;align-items:center;flex-wrap:wrap}.candidate{padding:8px 0;border-top:1px solid #304159;overflow-wrap:anywhere}pre{white-space:pre-wrap;overflow-wrap:anywhere;font:inherit;background:#0c1726;padding:12px;border-radius:8px;max-height:240px;overflow:auto}summary{cursor:pointer;color:#bfdbfe;min-height:36px}input{width:100%;padding:12px;background:#0b1524;color:#e2e8f0;border:1px solid #3b506c;border-radius:8px;font:inherit;font-size:16px;direction:ltr}code{overflow-wrap:anywhere;direction:ltr;display:inline-block}.note{border-right:3px solid #d5a74a;padding:8px 12px;color:#cbd5e1}.pager{display:flex;justify-content:space-between;align-items:center;gap:8px;margin:12px 0}@media(max-width:600px){body{padding:8px}.grid{grid-template-columns:1fr}.ds-tabs a{flex:0 0 auto}.card{padding:13px}.actions>*{width:100%;text-align:center}.ds-head h1{font-size:20px}}
</style></head><body><?php adminQuickNavStyles();adminQuickNav('direct_sms'); ?>
<main><header class="ds-head"><div><div class="muted">BankRelay Direct · بدون نیاز به بله</div><h1>واریزهای بانکی</h1><div class="muted">صندوق پیامک حساب‌های بانکی و بررسی سفارش‌های مرتبط</div></div><span class="pill <?= $online?'good':'warn' ?>"><?= $online?'● گوشی اخیراً در ارتباط بوده':($device?'● نیازمند بررسی اتصال':'● گوشی متصل نشده') ?></span></header>
<nav class="ds-tabs" aria-label="بخش‌ها"><?php foreach(['inbox'=>'صندوق واریزها','device'=>'اتصال گوشی','guide'=>'راهنما و عیب‌یابی'] as $k=>$label): ?><a href="?tab=<?=dsE($k)?>" class="<?=$tab===$k?'active':''?>" <?=$tab===$k?'aria-current="page"':''?>><?=dsE($label)?></a><?php endforeach;?></nav>
<?php if($notice!==''):?><div class="notice"><?=dsE($notice)?></div><?php endif;if($error!==''):?><div class="notice error"><?=dsE($error)?></div><?php endif;?>
<?php if($tab==='inbox'):?>
<div class="grid"><div class="card"><div class="muted">پیام‌های ثبت‌شده در صندوق</div><div class="big"><?=count($messages)?></div></div><div class="card"><div class="muted">آخرین پیامک بانکی ثبت‌شده</div><div class="big" style="font-size:16px"><?=dsE(dsDate($snapshot['last_sms']))?></div></div><div class="card"><div class="muted">روش تأیید</div><div class="big <?=$autoCount||$manualCount?'good':'warn'?>" style="font-size:16px"><?=$autoCount?'خودکار در '.$autoCount.' حساب':($manualCount?'دستی در '.$manualCount.' حساب':'فقط دریافت')?></div></div></div>
<div class="actions"><a class="btn primary" href="?tab=inbox">تازه‌سازی صندوق</a><a class="btn" href="?tab=device">اتصال گوشی</a></div>
<div class="note">پردازش مستقیم فقط با فعال‌سازی تنظیمات مالی، حساب مقصد شناخته‌شده، مبلغ دقیق، زمان معتبر و یک سفارش یکتا انجام می‌شود. در ارسال دستی ابتدا واریز واقعی را در حساب بانکی بررسی کنید.</div>
<?php $page=max(1,min(100,(int)($_GET['p']??1)));$totalPages=max(1,(int)ceil(count($messages)/20));$page=min($page,$totalPages); ?>
<div class="ds-list" style="margin-top:14px">
<?php if(!$messages):?><div class="card muted">هنوز پیامک جدیدی دریافت نشده است. ابتدا اتصال گوشی را آزمایش کنید.</div><?php endif;?>
<?php foreach(array_slice($messages,($page-1)*20,20) as $m): $candidates=$orderRead?dsCandidates($orders,$m):[]; ?>
<article class="message"><div class="msghead"><div><span class="muted"><?=($m['source']??'sms')==='manual'?'ارسال دستی':dsE($m['sender']??'POSTBANK').' (SMS)'?> · <?=dsE(dsDate($m['received_at']))?> (تهران)</span><div class="big"><?=$m['amount']===null?'مبلغ نیازمند بررسی':dsE(number_format((int)$m['amount'])).' ریال'?></div></div><span class="pill warn"><?=$m['amount']===null?'فرمت نامشخص':(!$orderRead?'بررسی سفارش در دسترس نیست':(count($candidates)===1?'یک سفارش هم‌مبلغ':(count($candidates)>1?'چند سفارش هم‌مبلغ':'سفارش هم‌مبلغ یافت نشد')))?></span></div>
<?php foreach(array_slice($candidates,0,5) as $o):?><div class="candidate"><strong><?=dsE($o['username']??$o['user']??'کاربر')?></strong> · شناسه: <?=dsE($o['id'])?> · <?=dsE($o['type']??'')?> · <?=dsE($o['plan']??'')?> · وضعیت سفارش: <?=dsE($o['status']??'')?> · <a style="color:#93c5fd" href="<?=dsE(pnvAdminUrl(($o['type']??'')==='تمدید'?'index.php?page=renews':'index.php?page=payments'))?>">بررسی در مدیریت سفارش‌ها</a></div><?php endforeach;?>
<?php if(count($candidates)>5):?><div class="muted">سفارش‌های هم‌مبلغ بیشتری وجود دارند؛ تأیید نیازمند بررسی است.</div><?php endif;?>
<?php if(isset($m['execution'])):?><div class="candidate">نتیجه پردازش: <strong><?=dsE($m['execution']['result']??'')?></strong><?php if(!empty($m['execution']['order'])):?> · <?=dsE($m['execution']['order']['user']??'')?> · <?=dsE($m['execution']['order']['tracking']??'')?><?php endif;?></div><?php endif;?>
<details><summary>متن پیامک و زمان دریافت پنل</summary><pre><?=dsE($m['body'])?></pre><div class="muted">ثبت در پنل: <?=dsE(dsDate($m['saved_at']))?></div></details>
</article><?php endforeach;?>
</div><div class="pager"><?php if($page>1):?><a class="btn" href="?tab=inbox&amp;p=<?=$page-1?>">قبلی</a><?php endif;?><span class="muted">صفحه <?=$page?> از <?=$totalPages?></span><?php if($page<$totalPages):?><a class="btn" href="?tab=inbox&amp;p=<?=$page+1?>">بعدی</a><?php endif;?></div>
<?php elseif($tab==='device'):?>
<div class="grid"><div class="card"><h2>وضعیت اتصال</h2><div class="<?=$online?'good':'warn'?>"><?=$online?'ارتباط اخیر موفق':($device?'اتصال نیازمند تست':'کلید صادر نشده')?></div><div class="muted">آخرین تماس: <?=dsE(dsDate($snapshot['last_contact']))?></div></div><div class="card"><h2>تست گوشی</h2><div class="muted"><?=dsE(dsDate($snapshot['last_test']))?></div><div class="muted">تست غیرمالی؛ مستقل از پیامک واقعی</div></div><div class="card"><h2>فرستنده‌های مجاز</h2><strong><?=count($allowedSenders)?> فرستنده</strong><div class="muted" style="overflow-wrap:anywhere"><?=dsE(implode(' · ',array_map('strtoupper',$allowedSenders)))?></div></div></div>
<section class="card" style="margin-top:12px"><h2>اتصال امن BankRelay Direct</h2><p class="muted">نشانی ثابت: <code>https://panel.ticketin.ir/sms-direct-ingest.php</code></p><p class="muted">کلید اختصاصی فقط یک‌بار در زمان ایجاد نمایش داده می‌شود. صدور کلید جدید، کلید قبلی را لغو می‌کند. پیام‌های قبل از صدور کلید پذیرفته نمی‌شوند.</p>
<?php if($token!==null):?><label for="pairKey">کلید اتصال (محرمانه)</label><input id="pairKey" readonly value="<?=dsE($token)?>" autocomplete="off" spellcheck="false"><p class="warn">کلید را در پیام یا تصویر منتشر نکنید.</p><?php endif;?>
<form method="post" action="?tab=device" class="actions"><input type="hidden" name="csrf" value="<?=dsE($csrf)?>"><button class="primary" type="submit" name="pair" value="1" onclick="return confirm('کلید قبلی لغو شود و کلید جدید صادر شود؟')">ایجاد کلید اتصال</button><?php if($device):?><button type="submit" name="revoke" value="1" class="danger" onclick="return confirm('اتصال فعلی گوشی لغو شود؟')">لغو اتصال</button><?php endif;?></form></section>
<section class="card"><h2>حساب اصلی — پست‌بانک</h2>
<p class="note">پیش از فعال‌سازی، ارسال خودکار مسیر قبلی بله و Listener پست‌بانک را متوقف کنید. شماره حساب پیامک و شماره کارت همان حساب که به مشتری نمایش داده می‌شود باید دقیقاً وارد شوند. SMS مدرک قطعی بانکی نیست؛ ارسال دستی فقط پس از بررسی واریز واقعی.</p>
<form method="post" action="?tab=device">
<input type="hidden" name="csrf" value="<?=dsE($csrf)?>">
<label>شماره حساب مقصد در پیامک<input name="bank_account" inputmode="numeric" autocomplete="off" value="<?=dsE($policy['account'])?>"></label>
<label>شماره کارت ۱۶ رقمی همین حساب در سفارش‌ها<input name="bank_card" inputmode="numeric" autocomplete="off" value="<?=dsE($policy['card'])?>"></label>
<label style="display:block;margin:10px 0"><input style="width:auto" type="checkbox" name="manual_payment" <?=$policy['manual']?'checked':''?>> فعال‌سازی پردازش پیام دستی تأییدشده توسط مدیر</label>
<label style="display:block;margin:10px 0"><input style="width:auto" type="checkbox" name="auto_payment" <?=$policy['auto']?'checked':''?>> فعال‌سازی پردازش پیامک‌های جدید خودکار (اعتماد به گوشی متصل)</label>
<label style="display:block;margin:10px 0"><input style="width:auto" type="checkbox" name="verified_legacy_off"> مسیرهای مالی موازی قبلی را متوقف کرده‌ام و حساب و کارت را بررسی کرده‌ام.</label>
<button class="primary" type="submit" name="save_payment_policy" value="1">ذخیره تنظیمات پردازش</button>
</form>
<p class="muted">خاموش کردن هر دو گزینه، پردازش جدید را متوقف می‌کند؛ صندوق و کلید اتصال حفظ می‌شوند. اجرای نامشخص خودکار تکرار نمی‌شود.</p></section>
<section class="card"><div class="ds-head" style="margin:0 0 10px"><div><h2 style="margin:0">حساب‌های بانکی دیگر</h2><div class="muted">هر حساب فرستنده، مقصد و مجوز مالی مستقل دارد.</div></div><a class="btn primary" href="#add-bank">+ افزودن بانک</a></div>
<p class="note">بانک جدید ابتدا در حالت «فقط دریافت» ثبت شود. برای فعال‌سازی مالی فقط قالب ساختاریافته‌ای که شماره حساب/کارت مقصد، مبلغ مثبت، تاریخ شمسی، ساعت و مانده مجزا دارد و با نمونه واقعی آزموده شده، پشتیبانی می‌شود. برای سایر قالب‌ها پردازش مالی غیرفعال باقی می‌ماند. نمونه پیامک ذخیره نمی‌شود.</p>
<?php foreach(array_merge(array_values($extraBanks),[['id'=>'','name'=>'','sender'=>'','account'=>'','card'=>'','format'=>'review','manual'=>false,'auto'=>false]]) as $bank): $new=$bank['id']==='';?>
<details class="card" style="background:#111f32;margin:10px 0" <?=$new?'id="add-bank" open':''?>>
<summary><strong><?=$new?'افزودن حساب بانکی':dsE($bank['name'])?></strong> <?php if(!$new):?><span class="pill <?=!empty($bank['manual'])||!empty($bank['auto'])?'good':'warn'?>"><?=!empty($bank['auto'])?'خودکار فعال':(!empty($bank['manual'])?'دستی فعال':'فقط دریافت')?></span><?php endif;?></summary>
<form method="post" action="?tab=device">
<input type="hidden" name="csrf" value="<?=dsE($csrf)?>">
<input type="hidden" name="bank_id" value="<?=dsE($bank['id'])?>">
<div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(210px,1fr))">
<label>نام بانک / حساب<input required name="bank_name" maxlength="60" style="direction:rtl" value="<?=dsE($bank['name'])?>" placeholder="نام دلخواه بانک"></label>
<label>فرستنده دقیق پیامک<input required name="bank_sender" maxlength="50" autocomplete="off" value="<?=dsE(strtoupper($bank['sender']))?>" placeholder="نام یا شماره فرستنده"></label>
<label>شماره حساب مقصد<input required name="extra_account" inputmode="numeric" autocomplete="off" value="<?=dsE($bank['account'])?>"></label>
<label>شماره کارت ۱۶ رقمی در سفارش‌ها<input required name="extra_card" inputmode="numeric" autocomplete="off" value="<?=dsE($bank['card'])?>"></label>
</div>
<label style="display:block;margin:10px 0">قالب پیامک<select name="bank_format" style="display:block;width:100%;padding:12px;background:#0b1524;color:#e2e8f0;border:1px solid #3b506c;border-radius:8px;font:inherit"><option value="review" <?=$bank['format']==='review'?'selected':''?>>فقط دریافت و بررسی — بدون تأیید مالی</option><option value="structured" <?=$bank['format']==='structured'?'selected':''?>>قالب ساختاریافته سازگار — نیازمند نمونه معتبر</option></select></label>
<label>نمونه واقعی پیامک واریز (هنگام فعال‌سازی یا تغییر تنظیمات مالی)<textarea name="bank_sample" autocomplete="off" maxlength="1000" rows="5" style="width:100%;padding:12px;background:#0b1524;color:#e2e8f0;border:1px solid #3b506c;border-radius:8px;font:inherit;direction:rtl" placeholder="متن کامل واریز"></textarea></label>
<label style="display:block;margin:10px 0"><input type="checkbox" style="width:auto" name="bank_manual" <?=!empty($bank['manual'])?'checked':''?>> پردازش دستی پس از بررسی واقعی واریز</label>
<label style="display:block;margin:10px 0"><input type="checkbox" style="width:auto" name="bank_auto" <?=!empty($bank['auto'])?'checked':''?>> پردازش خودکار پیامک‌های جدید این حساب</label>
<label style="display:block;margin:10px 0"><input type="checkbox" style="width:auto" name="bank_verified"> نمونه، مقصد و مبلغ را با بانک بررسی کرده‌ام و مسیرهای مالی موازی متوقف‌اند.</label>
<div class="actions"><button type="submit" class="primary" name="save_bank" value="1"><?=$new?'افزودن حساب':'ذخیره تنظیمات حساب'?></button><?php if(!$new):?><button type="submit" class="danger" name="delete_bank" value="1" formnovalidate onclick="return confirm('حساب حذف شود؟ تاریخچه و ثبت عملیات حفظ می‌شود.')">حذف حساب</button><?php endif;?></div>
</form>
</details>
<?php endforeach;?>
</section>
<?php else:?>
<section class="card"><h2>راهنمای راه‌اندازی</h2><ol><li>در تب اتصال گوشی، کلید جدید صادر کنید.</li><li>نسخه BankRelay Direct را نصب و کلید را در بخش اتصال مستقیم وارد کنید.</li><li>برای هر حساب، نام بانک و فرستنده دقیق پیامک را هم در پنل و هم در گوشی ثبت کنید؛ دریافت SMS را روشن کنید.</li><li>تست اتصال را از گوشی اجرا و آخرین زمان تست در پنل را بررسی کنید.</li><li>با اولین پیامک واقعی، متن و مبلغ و سفارش احتمالی را بررسی کنید.</li></ol><p class="note">اگر تست موفق است ولی SMS نمی‌رسد، مجوز دریافت، Autostart، محدودیت باتری، شبکه و فیلتر فرستنده را در گوشی بررسی کنید. تست شبکه اثبات تحویل SMS نیست.</p></section>
<?php endif;?>
</main></body></html>
