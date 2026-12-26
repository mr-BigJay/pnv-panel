<?php
// The receipt is browser telemetry only. Never write to the order or payment stores.
function checkoutReceiptPath(array $order): string {
    $key = hash('sha256', serialize([$order['user'], $order['id'], $order['created_at'] ?? 0]));
    return xuiLocksDir() . '/checkout-' . $key . '.json';
}

function checkoutDelivery(array $order, array $row): ?array {
    if (!instantPayOrderBindsCsv($order,$row)) return null;
    $proof = instantPayRenewProvisionEvidence($row,$order);
    if (empty($proof['ok'])) return null;
    $record = xuiRenewProvisionStoreRead($proof['provision_key']);
    $at = (int)($record['done_at'] ?? 0);
    if ($at <= 0 || ($record['state'] ?? '') !== 'done' || $record['result'] !== $proof['result']) return null;
    instantPayApplyRenewProvisionMeta($order,$proof['result']);
    $kind = $order['type'] === 'خرید' ? 'purchase' :
        (($order['renew_outcome'] ?? '') === 'reserved' ? 'reserved' : 'renewal');
    return ['at'=>$at, 'kind'=>$kind, 'result'=>$proof['result'], 'link'=>$proof['link']];
}

// Read-only join. A manually completed payment can precede the JSON status sync.
function checkoutVerifiedOrders(string $user): array {
    $groups = [];
    foreach (instantPayLoad() as $o) {
        if (is_array($o) && ($o['user'] ?? '') === $user && !empty($o['id'])) {
            $groups[(int)($o['created_at'] ?? 0)][] = $o;
        }
    }
    if (!$groups) return [];
    $found = [];
    foreach (xuiLoadPayments() as $row) {
        if (trim($row[6] ?? '') !== 'تایید شد') continue;
        $matches = [];
        foreach ($groups[(int)($row[8] ?? 0)] ?? [] as $o) {
            if (instantPayOrderBindsCsv($o,$row)) $matches[] = $o;
        }
        if (count($matches) !== 1) continue;
        $o = $matches[0];
        $found[$o['id']][] = [$o, $row];
    }
    $verified = [];
    foreach ($found as $id=>$pairs) {
        if (count($pairs) !== 1) continue;
        [[$o,$row]] = $pairs;
        $delivery = checkoutDelivery($o,$row);
        if ($delivery) $verified[$id] = $delivery + ['order'=>$o,'row'=>$row];
    }
    return $verified;
}

function checkoutRecoveredView(array $order): ?array {
    $entry = checkoutVerifiedOrders($order['user'])[$order['id']] ?? null;
    if (!$entry || $entry['order'] !== $order) return null;
    $order['status'] = 'paid';
    $order['link'] = $entry['link'];
    instantPayApplyRenewProvisionMeta($order,$entry['result']);
    return instantPayPublicView($order);
}

function checkoutMissingResults(string $user, int $now): array {
    $results = [];
    foreach (checkoutVerifiedOrders($user) as $entry) {
        $at = $entry['at'];
        if ($at < $now-48*3600 || $at > $now) continue;
        $o = $entry['order'];
        $path = checkoutReceiptPath($o);
        $data = is_file($path) ? json_decode(file_get_contents($path),true) : [];
        foreach (['purchase','reserved','renewal'] as $kind) {
            if (!empty($data[$kind]['displayed'])) continue 2;
        }
        $results[] = [
            'id'=>(string)$o['id'], 'kind'=>$entry['kind'], 'at'=>$at,
            'queued'=>!empty($entry['result']['queued_behind']) || !empty($o['queued_behind']),
            'plan'=>(string)($entry['row'][2] ?? ''),
            'code'=>(int)$o['code'],
            'date'=>pnvFormatJalaliDate($at).' · '.pnvFormatTehranTime($at,true)
        ];
    }
    usort($results,static fn($a,$b)=>$b['at']<=>$a['at']);
    return $results;
}

function checkoutReceiptRecord(?array $order, string $user, string $event, string $kind): bool {
    if (!$order || $user === '' || ($order['user'] ?? '') !== $user ||
        empty($order['id']) ||
        !in_array($event, ['displayed','returned'], true)) return false;

    if (($order['status'] ?? '') !== 'paid') {
        $entry = checkoutVerifiedOrders($user)[$order['id']] ?? null;
        if (!$entry) return false;
        $expected = $entry['kind'];
    } elseif (($order['type'] ?? '') === 'خرید') {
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

    $data = is_array($data) ? $data : [];
    $delivery = checkoutDelivery($order,$row);
    if ($delivery) $data[$delivery['kind']]['delivered'] = $delivery['at'];
    return $data;
}

function checkoutReceiptBadge(array $row): string {
    $data = checkoutReceiptData($row);
    $html = '<small class="pnvReceipt" dir="ltr">';
    foreach (['delivered'=>['Delivered','تحویل یا ثبت رزرو'], 'displayed'=>['index','نمایش نتیجه'], 'returned'=>['check','بازگشت مرحله سوم یا تایید پیام داشبورد']] as $event=>[$name,$label]) {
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
        $html .= '<span tabindex="0" role="checkbox" aria-readonly="true" aria-checked="'.($times ? 'true' : 'false')
            .'" aria-label="'.$name.' · '.$title.'" title="'.$title.'">'.$name.'</span>';
    }
    return $html.'</small>';
}
