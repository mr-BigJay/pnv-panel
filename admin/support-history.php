<?php
require_once __DIR__.'/order_time.php';
require_once dirname(__DIR__).'/subscription_lib.php';
require_once dirname(__DIR__).'/instant_pay_lib.php';
require_once dirname(__DIR__).'/sub_usage_lib.php';

function pnvSupportHistory(string $user, array $rows, array $orders): array {
    $groups = ['buys'=>[], 'renews'=>[], 'deposits'=>[]];
    $mine = [];
    foreach ($rows as $row) {
        if (!is_array($row) || !pnvPaymentUsernameMatches($row[0] ?? '', $user)) continue;
        $type = trim($row[9] ?? '');
        if (!pnvPaymentRowIsBuy($type) && $type !== 'تمدید') continue;
        $mine[] = $row;
    }
    // Tracking codes can be reused. Bind the complete row, even if a CSV index moved.
    $byTime = [];
    foreach ($orders as $order) {
        if (is_array($order) && pnvPaymentUsernameMatches($order['user'] ?? '', $user)) {
            $byTime[(int)($order['created_at'] ?? 0)][] = $order;
        }
    }
    [$names,$cache] = pnvOrderNames($mine);
    $cleared = pnvUserClearedLinkLookup($user);

    foreach ($mine as $r) {
        $renew = trim($r[9] ?? '') === 'تمدید' || preg_match('~^https?://~i',trim($r[1] ?? ''));
        $status = trim($r[6] ?? '') ?: 'درحال بررسی';
        $approved = $status === 'تایید شد';
        $link = trim($renew ? ($r[1] ?? '') : ($approved ? ($r[7] ?? '') : ''));
        if (!filter_var($link,FILTER_VALIDATE_URL) || !preg_match('~^https?://~i',$link)) $link = '';
        $key = pnvOrderKey($link);
        $usage = $cache[strtolower($key)] ?? [];
        $email = $key ? trim($usage['email'] ?? '') : '';
        $activity = '';
        if (!$renew && $approved && !empty($usage['ok']) && ($usage['source'] ?? '') === 'panel'
            && time() - (int)($usage['updated_at'] ?? 0) <= subUsageTtlSeconds()) {
            $activity = subUsageIsDisplayExpired($usage) ? 'منقضی' : 'فعال';
        }
        $fallback = $renew ? ($names[$r[0]][$key] ?? '') : trim($r[1] ?? '');
        $name = $email ?: ($fallback ?: ($key ? explode('|',$key)[1] : 'نام نامشخص'));
        $created = (int)($r[8] ?? 0);
        $matches = array_filter($byTime[$created] ?? [], static fn($o)=>instantPayOrderBindsCsv($o,$r));
        $order = count($matches) === 1 ? reset($matches) : [];
        $amount = (int)($r[12] ?? 0);
        $received = (int)($order['payment_received_at'] ?? 0);
        $bank = $received > 0 && $amount > 0 && (int)($order['matched_amount'] ?? 0) === $amount
            && trim($order['matched_text'] ?? '') !== '';
        $clock = pnvOrderClock($r);
        $label = $clock['deposit'] ? 'پرداخت' : 'ثبت درخواست';
        if (!$clock['deposit'] && $bank) {
            $clock = pnvOrderClock([8=>$received]);
            $label = 'دریافت';
        }
        if ($bank && !$approved) {
            $status = match ($order['status'] ?? '') {
                'payment_received_provision_failed'=>'واریز شد، تحویل ناموفق',
                'processing','payment_received'=>'واریز شد، در حال پردازش',
                default=>'واریز شد، نیازمند بررسی'
            };
        }
        if (!empty($order['free_request']) || ($amount === 0 && (int)($r[11] ?? 0) === 100)) {
            $label = 'ثبت رایگان';
        }
        $item = [
            'activity'=>$activity,
            'name'=>$name, 'email'=>$email !== '', 'status'=>$status, 'approved'=>$approved,
            'type'=>$renew ? 'تمدید' : 'خرید', 'plan'=>$r[2] ?? '', 'tracking'=>$r[3] ?? '',
            'link'=>isset($cleared[pnvNormalizeSubLink($link)]) ? '' : $link,
            'created'=>$created, 'clock'=>$clock, 'label'=>$label, 'amount'=>$amount,
            'reason'=> $status === 'رد شد' ? ($r[7] ?? '') : ''
        ];
        $groups[$renew ? 'renews' : 'buys'][] = $item;
        // Never infer a deposit from a plan price or a pending invoice.
        if ($amount > 0 && empty($order['free_request']) && ($bank || $approved)) {
            $item['source'] = $bank ? 'واریز بانکی' : 'تایید پنل';
            $groups['deposits'][] = $item;
        }
    }
    foreach ($groups as &$list) {
        usort($list,static fn($a,$b)=>$b['clock']['ts'] <=> $a['clock']['ts']);
    }
    return $groups;
}

function pnvRenderSupportHistory(string $user, array $profile): void {
    $e = static fn($s)=>htmlspecialchars((string)$s, ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $warning = '';
    try {
        $orders = instantPayLoad();
    } catch (RuntimeException $error) {
        $orders = [];
        $warning = 'سوابق بانکی در دسترس نیست. فقط اطلاعات پنل نمایش داده می‌شود.';
    }
    $groups = pnvSupportHistory($user,xuiLoadPayments(),$orders);
    $tabs = ['buys'=>'خریدها','renews'=>'تمدیدها','deposits'=>'واریزها'];
?>
<style><?php require __DIR__.'/support-history.css'; ?></style>
<div class="profileOverlay" onclick="closeProfileModal()"></div>
<section class="profileModal sh" role="dialog" aria-modal="true" aria-label="سوابق کاربر" dir="rtl">
  <header><strong>سوابق <bdi><?= $e($user) ?></bdi></strong>
    <button type="button" class="profileCloseBtn" aria-label="بستن" onclick="closeProfileModal()">✕</button>
  </header>
  <div class="shInfo"><span>موبایل <bdi><?= $e($profile['mobile'] ?? '—') ?></bdi></span>
    <span>معرف <bdi><?= $e($profile['referrer'] ?? '—') ?></bdi></span></div>
  <?php if ($warning): ?><p role="alert"><?= $warning ?></p><?php endif ?>
  <div class="shTabs">
    <?php foreach ($tabs as $id=>$title): ?>
    <input type="radio" name="supportHistory" id="sh-<?= $id ?>" <?= $id==='buys'?'checked':'' ?>>
    <label for="sh-<?= $id ?>"><?= $title ?> <span><?= count($groups[$id]) ?></span></label>
    <?php endforeach ?>
    <?php foreach ($tabs as $id=>$title): $deposit=$id==='deposits'; ?>
    <section class="shList" aria-label="<?= $title ?>" id="list-<?= $id ?>">
      <?php if (!$groups[$id]): ?><p class="emptySubs">سابقه‌ای برای نمایش وجود ندارد.</p><?php endif ?>
      <?php foreach ($groups[$id] as $v): $t=$v['clock']; ?>
      <article>
        <div class="shHead">
          <strong title="<?= $v['email']?'email پنل':'نام یا شناسه ثبت‌شده' ?>"><bdi><?= $e($v['name']) ?></bdi></strong>
          <span class="shBadge <?= $v['approved'] && ($deposit || $v['activity']!=='منقضی')?'shOk':'' ?>"><?= $e(!$deposit && $v['activity'] ? $v['activity'] : $v['status']) ?></span>
        </div>
        <div class="shGrid">
          <div><?= $deposit ? $v['type'].' · '.$v['source'] : $e($v['plan']) ?>
            <small>پیگیری <bdi><?= $e($v['tracking'] ?: '—') ?></bdi></small>
          </div>
          <div><?php if ($v['amount']>0): ?><strong><bdi><?= number_format($v['amount']) ?></bdi> ریال</strong><?php endif ?>
            <small><?= $t['ts'] ? $v['label'].' <bdi dir="ltr">'.$t['date'].' · '.$t['time'].'</bdi>' : 'زمان نامشخص' ?></small>
          </div>
        </div>
        <?php if (!$deposit && $v['link']): ?>
        <div class="shLink">
          <input dir="ltr" aria-label="لینک اشتراک" readonly value="<?= $e($v['link']) ?>">
          <button type="button" onclick="copySub(this)">کپی</button>
          <?php if ($id==='buys' && $v['approved']): ?>
          <details><summary aria-label="عملیات اشتراک">⋮</summary>
            <button type="button" data-user="<?= $e($user) ?>" data-tracking="<?= $e($v['tracking']) ?>"
              data-timestamp="<?= $v['created'] ?>" onclick="clearSubLink(this)">حذف لینک</button>
          </details>
          <?php endif ?>
        </div>
        <?php elseif (!$deposit && $v['approved']): ?><small>لینک اشتراک در دسترس نیست.</small><?php endif ?>
        <?php if ($v['reason']): ?><small><?= $e($v['reason']) ?></small><?php endif ?>
      </article>
      <?php endforeach ?>
    </section>
    <?php endforeach ?>
  </div>
</section>
<?php
}
