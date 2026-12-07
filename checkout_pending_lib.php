<?php

require_once __DIR__ . '/instant_pay_lib.php';
require_once __DIR__ . '/subscription_lib.php';

function pnvPendingCheckouts(string $username): array
{
    $orders = ['خرید' => [], 'تمدید' => []];
    $openOrders = [];
    $now = time();

    foreach(instantPayLoad() as $item){
        $type = instantPayNormalizeType($item['type'] ?? '');
        $status = $item['status'] ?? '';
        $awaitingPayment = $status === 'waiting'
            && intval($item['expires_at'] ?? 0) > $now;
        if(($item['user'] ?? '') !== $username || empty($item['id'])
            || (!$awaitingPayment && !in_array($status, ['payment_received', 'processing'], true))){
            continue;
        }

        $key = $type . ':' . intval($item['created_at'] ?? 0) . ':' . instantPayTrackingCode($item);
        $openOrders[$key] = $item;
    }

    $file = pnvPaymentsCsvPath();
    $handle = is_file($file) ? fopen($file, 'r') : false;
    if($handle === false){
        return $orders;
    }

    while(($row = fgetcsv($handle, 0, ',', '"', "\\")) !== false){
        $tracking = trim((string)($row[3] ?? ''));
        $rowType = trim((string)($row[9] ?? ''));
        if(!pnvPaymentUsernameMatches($row[0] ?? '', $username)
            || !instantPayCsvRowAdminAwaitingApproval($row)
            || $tracking === ''
            || (!pnvPaymentRowIsBuy($rowType) && $rowType !== 'تمدید')){
            continue;
        }

        $type = instantPayNormalizeType($rowType);
        $key = $type . ':' . intval($row[8] ?? 0) . ':' . instantPayNormalizeTracking($tracking);
        $item = $openOrders[$key] ?? null;
        if(strpos($tracking, 'AUTO-') === 0
            && (!$item || !instantPayInstantOrderMatchesCsvRow($item, $row))){
            continue;
        }

        $instantId = (string)($item['id'] ?? '');
        $id = $instantId !== ''
            ? $instantId
            : 'manual-' . hash('sha256', serialize(array_slice($row, 0, 6)));
        $payment = $item ? instantPayPublicView($item) : [];
        $orders[$type][$id] = [
            'id' => $id,
            'instant_id' => $instantId,
            'plan' => (string)($row[2] ?? ''),
            'tracking' => $tracking,
            'amount_text' => $payment['amount_text'] ?? '',
            'awaiting_payment' => ($payment['status'] ?? '') === 'waiting',
            'remaining' => $payment['remaining'] ?? 0,
            'checkout_view' => ($payment['status'] ?? '') === 'waiting' ? [
                'id' => $instantId, 'status' => 'waiting',
                'amount' => $payment['amount'], 'amount_text' => $payment['amount_text'],
                'remaining' => $payment['remaining'], 'card' => $payment['card'],
                'card_name' => $payment['card_name'], 'plan' => $payment['plan'],
                'plan_value' => $item['plan_value'] ?? $payment['plan'],
                'subname' => $payment['subname'], 'sub' => $payment['sub'],
            ] : null,
            'card' => $payment['card'] ?? '',
            'card_name' => $payment['card_name'] ?? '',
            'created_at' => intval($row[8] ?? 0),
        ];
    }

    fclose($handle);
    foreach($orders as &$group){
        uasort($group, static function($left, $right){
            return $right['created_at'] <=> $left['created_at'];
        });
    }
    unset($group);

    return $orders;
}

function pnvResumeCheckout(string $username, string $type): ?array
{
    if(!isset($_GET['pending'])){
        return null;
    }

    $id = is_string($_GET['pending']) ? $_GET['pending'] : '';
    $orders = pnvPendingCheckouts($username);
    if(!isset($orders[$type][$id])){
        header('Location: dashboard.php');
        exit;
    }

    return $orders[$type][$id];
}
