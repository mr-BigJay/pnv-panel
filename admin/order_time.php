<?php
require_once dirname(__DIR__).'/pnv_date_bootstrap.php';
require_once dirname(__DIR__).'/date_lib.php';

function pnvOrderClock(array $row): array {
    $day = trim(pnvDigitsToLatin((string)($row[4] ?? '')));
    $clock = trim(pnvDigitsToLatin((string)($row[5] ?? '')));
    $ts = 0;
    $seconds = false;
    if (preg_match('~^(\d{4})[/-](\d{1,2})[/-](\d{1,2})$~D', $day, $m)
        && preg_match('/^(?:[01]?\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/D', $clock)) {
        $day = sprintf('%04d/%02d/%02d', $m[1], $m[2], $m[3]);
        $ts = pnvParseDateTimeToTimestamp($day.' '.$clock);
        if ($ts <= 0 || ($m[1] >= 1700 ? date('Y/m/d',$ts) : pnvFormatJalaliDate($ts)) !== $day) $ts = 0;
        $seconds = substr_count($clock, ':') === 2;
    }
    $deposit = $ts > 0;
    if (!$deposit) $ts = max(0, (int)($row[8] ?? 0));
    return [
        'ts'=>$ts, 'deposit'=>$deposit,
        'date'=>$ts ? pnvFormatJalaliDate($ts) : '—',
        'time'=>$ts ? pnvFormatTehranTime($ts, $deposit && $seconds) : '—'
    ];
}

function pnvNewestOrders(array &$orders): void {
    foreach ($orders as &$entry) $entry['order_clock'] = pnvOrderClock($entry['data']);
    unset($entry);
    usort($orders, static function($a,$b){
        return ($b['order_clock']['ts'] <=> $a['order_clock']['ts'])
            ?: ((int)$b['index'] <=> (int)$a['index']);
    });
}

function pnvOrderStamp(array $when): string {
    if (!$when['ts']) return '<span class="pnvStamp">زمان نامشخص</span>';
    return '<span class="pnvStamp">'.($when['deposit'] ? 'واریز' : 'ثبت درخواست')
        .'<bdi dir="ltr">'.$when['date'].' · '.$when['time'].'</bdi></span>';
}

function pnvOrderKey($link): string {
    if (!preg_match('~^https?://([a-z0-9.-]+)(?::\d+)?/sub/([a-z0-9_-]+)(?:[/?#]|$)~i',trim((string)$link),$m)) return '';
    return strtolower($m[1]).'|'.$m[2];
}

function pnvOrderNames(array $payments): array {
    $names = [];
    foreach ($payments as $p) {
        $key = pnvOrderKey($p[7] ?? '');
        if ($key && trim($p[9] ?? '') !== 'تمدید' && trim($p[6] ?? '') === 'تایید شد') {
            $names[$p[0]][$key] = trim($p[1] ?? '');
        }
    }
    $file = dirname(__DIR__).'/db/sub_usage_cache.json';
    $cache = is_readable($file) ? json_decode(file_get_contents($file),true) : [];
    return [$names,$cache];
}

function pnvOrderIdentity(array $p, bool $renew, array $lookup): string {
    [$names,$cache] = $lookup;
    $key = pnvOrderKey($p[$renew ? 1 : 7] ?? '');
    [$host,$id] = explode('|',$key.'|');
    $email = $key ? trim($cache[strtolower($key)]['email'] ?? '') : '';
    $name = $email ?: ($renew ? ($names[$p[0]][$key] ?? '') : trim($p[1] ?? ''));
    if (!$name || preg_match('~^https?://~i',$name)) $name = 'نام نامشخص';
    $escape = static fn($s)=>htmlspecialchars($s,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8');
    $label = $id ? explode('.',$host)[0].'-'.$id : 'بدون شناسه';
    $sub = $renew && $id
        ? '<button type="button" class="subCopyBtn" title="کپی SubID" onclick="copyRenewSubId(this)" data-subid="'.$escape($id).'">'.$escape($label).'</button>'
        : '<bdi>'.$escape($label).'</bdi>';
    return '<div class="pnvIdentity"><bdi title="'.($email ? 'email پنل' : 'نام ثبت‌شده').'">'.$escape($name).'</bdi>'.$sub.'</div>';
}
