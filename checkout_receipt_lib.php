<?php
// The receipt is browser telemetry only. Never write to the order or payment stores.
function checkoutReceiptPath(array $order): string {
    $key = hash('sha256', serialize([$order['user'], $order['id'], $order['created_at'] ?? 0]));
    return xuiLocksDir() . '/checkout-' . $key . '.json';
}

function checkoutReceiptRecord(?array $order, string $user, string $event, string $kind): bool {
    if (!$order || $user === '' || ($order['user'] ?? '') !== $user ||
        empty($order['id']) || ($order['status'] ?? '') !== 'paid' ||
        !in_array($event, ['displayed','acknowledged'], true)) return false;

    if (($order['type'] ?? '') === 'خرید') {
        $expected = 'purchase';
    } elseif (($order['type'] ?? '') === 'تمدید') {
        $public = instantPayPublicView($order);
        $expected = ($public['renew_outcome'] ?? '') === 'reserved' ? 'reserved' : 'renewal';
    } else return false;
    if ($kind !== $expected) return false;

    $path = checkoutReceiptPath($order);
    $lock = @fopen(xuiLocksDir().'/checkout-receipts.lock', 'c');
    if (!$lock) throw new RuntimeException();
    try {
        if (!flock($lock, LOCK_EX)) throw new RuntimeException();
        $data = is_file($path) ? json_decode(file_get_contents($path), true) : [];
        if (!is_array($data)) throw new RuntimeException();
        if (isset($data[$kind][$event])) return true;
        $data[$kind][$event] = time();
        $tmp = $path.'.tmp';
        $json = json_encode($data, JSON_THROW_ON_ERROR);
        if (file_put_contents($tmp, $json) !== strlen($json) || !rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException();
        }
        return true;
    } finally { fclose($lock); }
}

function checkoutReceiptBadge(array $row): string {
    if (trim($row[6] ?? '') !== 'تایید شد' || !function_exists('instantPayOrderBindsCsv')) return '';
    static $index = null;
    if ($index === null) {
        $index = [];
        foreach (instantPayLoad() as $o) {
            if (is_array($o)) $index[(int)($o['created_at'] ?? 0)][] = $o;
        }
    }
    $matches = [];
    foreach ($index[(int)($row[8] ?? 0)] ?? [] as $o) {
        if (instantPayOrderBindsCsv($o,$row)) $matches[] = $o;
    }
    if (count($matches) !== 1) return '';
    $order = $matches[0];
    $path = checkoutReceiptPath($order);
    $data = is_file($path) ? json_decode(@file_get_contents($path) ?: '{}', true) : [];
    $lines = [];
    $clock = static fn($t) => (new DateTimeImmutable('@'.(int)$t))->setTimezone(new DateTimeZone('Asia/Tehran'))->format('Y/m/d H:i:s');
    foreach (['reserved'=>'رزرو','renewal'=>'تمدید','purchase'=>'خرید'] as $kind=>$label) {
        if (!empty($data[$kind]['displayed'])) $lines[] = 'نمایش پیام '.$label.' در مرورگر · '.$clock($data[$kind]['displayed']);
        if (!empty($data[$kind]['acknowledged'])) $lines[] = 'کاربر «متوجه شدم» را زد · '.$label.' · '.$clock($data[$kind]['acknowledged']);
    }
    $color = $lines ? '#86efac' : '#b4c2d5';
    return '<small dir="rtl" style="grid-column:1/-1;width:100%;font-size:11px;line-height:1.9;white-space:normal;color:'.$color.'">'
        .($lines ? implode('<br>', $lines) : 'گزارش نمایش پیام ثبت نشده').'</small>';
}
