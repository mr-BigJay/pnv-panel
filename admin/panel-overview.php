<?php
// Only render from the authenticated dashboard. Do not query remote panels here.
if (!function_exists('pnvAdminIsLoggedIn') || !pnvAdminIsLoggedIn()) {
    http_response_code(403);
    return;
}
(static function ($buy, $renew, $unread, $configured) {
    $clock = new DateTimeImmutable('today', new DateTimeZone('Asia/Tehran'));
    $days = [];
    for ($i = 29; $i >= 0; --$i) {
        $days[$clock->modify("-$i days")->format('Y-m-d')] = 0;
    }
    $records = null;
    if (function_exists('instantPayPath') && is_readable(instantPayPath())) {
        $records = json_decode((string)@file_get_contents(instantPayPath()), true);
    }
    if (is_array($records)) {
        foreach ($records as $record) {
            if (($record['status'] ?? '') !== 'paid' || ($record['paid_at'] ?? 0) <= 0) continue;
            $date = $clock->setTimestamp((int)$record['paid_at'])->format('Y-m-d');
            $amount = (int)($record['matched_amount'] ?? 0);
            if ($amount <= 0) $amount = instantPayNormalizeItemAmountRial($record);
            if (isset($days[$date]) && $amount > 0) $days[$date] += $amount;
        }
    }
    $queue = function_exists('xuiLocksDir') ? xuiLocksDir().'/renew_health.json' : '';
    $read = static function ($path) {
        if (!$path || !is_readable($path)) return [];
        $data = json_decode((string)@file_get_contents($path), true);
        return is_array($data) ? $data : [];
    };
    $report = $read($queue);
    $last = (int)($report['checked_at'] ?? 0);
    $device = $read('/var/lib/pnv-direct-sms/state.json')['health'] ?? [];
    $ago = (int)($device['at'] ?? 0);
    $battery = (int)($device['battery'] ?? -1);
    $url = static fn($p) => htmlspecialchars(pnvAdminUrl($p), ENT_QUOTES, 'UTF-8');
?>
<section class="pnvOverview">
    <div class="pnvCounts">
        <?php foreach (['payments'=>['خرید در انتظار',$buy], 'renews'=>['تمدید در انتظار',$renew], 'support'=>['پیام خوانده‌نشده',$unread]] as $page=>[$label,$count]) { ?>
        <a href="<?= $url('index.php?page='.$page) ?>"><b><?= number_format((int)$count) ?></b><?= $label ?></a>
        <?php } ?>
    </div>
    <div class="pnvPanels">
        <section class="pnvTrend">
            <h3>پرداخت‌های آنی تأییدشده</h3>
            <?php if (!is_array($records)) { ?>
            <p>گزارش پرداخت آنی در دسترس نیست.</p>
            <?php } else { ?>
            <strong>امروز <?= number_format(end($days)) ?> ریال</strong>
            <p>دیروز <?= number_format(prev($days)) ?> ریال</p>
            <div class="pnvPeriod">
                <button type="button" aria-pressed="true" data-days="7">۷ روز</button>
                <button type="button" aria-pressed="false" data-days="30">۳۰ روز</button>
            </div>
            <div class="pnvBars" dir="ltr" aria-label="مبلغ ثبت‌شده به تفکیک روز">
                <?php foreach ($days as $date=>$value) { ?>
                <button type="button" data-value="<?= $value ?>" aria-label="<?= $date ?> · <?= number_format($value) ?> ریال"></button>
                <?php } ?>
            </div>
            <output class="pnvDay" aria-live="polite"></output>
            <?php } ?>
        </section>
        <section class="pnvHealthList">
            <h3>وضعیت سرویس‌ها</h3>
            <a href="<?= $url('index.php?page=renews') ?>">صف رزرو <b><?= !$last ? 'بدون گزارش' : (time()-$last > 300 ? 'گزارش قدیمی' : (empty($report['ok']) ? 'نیازمند بررسی' : 'فعال')) ?></b></a>
            <a href="<?= $url('index.php?page=quota') ?>">مدیریت فریز حجم <b>فریز و آزادسازی</b></a>
            <a href="<?= $url('xui-servers.php') ?>">سرورها <b><?= $configured ? 'پیکربندی شده' : 'بررسی تنظیمات' ?></b></a>
            <?php if (is_file(__DIR__.'/sms-inbox.php')) { ?>
            <a href="<?= $url('sms-inbox.php?tab=device') ?>">BankRelay <b><?= $ago ? floor(max(0,time()-$ago)/60).' دقیقه پیش' : 'بدون گزارش' ?><?= $ago && $battery>=0 && $battery<=100 ? ' · باتری '.$battery.'٪' : '' ?></b></a>
            <a href="<?= $url('sms-inbox.php') ?>">ارسال خودکار گوشی <b><?= !$ago ? 'نامشخص' : (!empty($device['auto']) ? 'روشن در آخرین گزارش' : 'خاموش در آخرین گزارش') ?></b></a>
            <?php } ?>
        </section>
    </div>
</section>
<?php
})($pendingPaymentsCount ?? 0, $pendingRenewsCount ?? 0,
    isset($supportData) && function_exists('supportAdminUnreadTotal') ? supportAdminUnreadTotal($supportData) : ($supportUnreadCount ?? 0),
    !empty($xuiConfigured));
