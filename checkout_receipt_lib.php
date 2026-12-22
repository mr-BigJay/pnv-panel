<?php
// The receipt is browser telemetry only. Never write to the order or payment stores.
function checkoutReceiptPath(array $order): string {
    $key = hash('sha256', serialize([$order['user'], $order['id'], $order['created_at'] ?? 0]));
    return xuiLocksDir() . '/checkout-' . $key . '.json';
}

function checkoutReceiptRecord(?array $order, string $user, string $event, string $kind): bool {
    if (!$order || $user === '' || ($order['user'] ?? '') !== $user ||
        empty($order['id']) || ($order['status'] ?? '') !== 'paid' ||
        !in_array($event, ['displayed','returned'], true)) return false;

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

function checkoutReceiptData(array $row): array {
    if (trim($row[6] ?? '') !== 'تایید شد' || !function_exists('instantPayOrderBindsCsv')) return [];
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
    if (count($matches) !== 1) return [];
    $order = $matches[0];
    $path = checkoutReceiptPath($order);
    $data = is_file($path) ? json_decode(@file_get_contents($path) ?: '{}', true) : [];

    return is_array($data) ? $data : [];
}

function checkoutReceiptBadge(array $row): string {
    $data = checkoutReceiptData($row);
    $html = '<small class="pnvReceipt" dir="ltr">';
    foreach (['displayed'=>['index','نمایش پیام مرحله سوم'], 'returned'=>['check','کلیک روی بازگشت مرحله سوم']] as $event=>[$name,$label]) {
        $times = [];
        foreach (['reserved'=>'رزرو','renewal'=>'تمدید','purchase'=>'خرید'] as $kind=>$type) {
            $at = $data[$kind][$event] ?? null;
            if (is_int($at) && $at > 0) $times[$at] = $type;
        }
        $title = $label.' · ثبت نشده';
        if ($times) {
            $at = min(array_keys($times));
            $clock = (new DateTimeImmutable('@'.$at))->setTimezone(new DateTimeZone('Asia/Tehran'));
            $title = $label.' · '.$times[$at].' · '.$clock->format('Y/m/d H:i:s');
        }
        $html .= '<span role="checkbox" aria-readonly="true" aria-checked="'.($times ? 'true' : 'false')
            .'" aria-label="'.$name.' · '.$title.'" title="'.$title.'">'.$name.'</span>';
    }
    return $html.'</small>';
}
