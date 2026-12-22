<?php
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' ||
    ($_SERVER['HTTP_X_CHECKOUT_RECEIPT'] ?? '') !== '1' ||
    ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin') !== 'same-origin') {
    http_response_code(403);
    exit;
}
session_start(['read_and_close'=>true]);
$user = $_SESSION['user'] ?? '';
if (!is_string($user) || $user === '') { http_response_code(401); exit; }
foreach (['id','event','kind'] as $field) {
    if (!is_string($_POST[$field] ?? null) || strlen($_POST[$field]) > 80) {
        http_response_code(400);
        exit;
    }
}
require_once __DIR__.'/instant_pay_lib.php';
require_once __DIR__.'/checkout_receipt_lib.php';
try {
    $ok = checkoutReceiptRecord(instantPayGet($_POST['id']), $user, $_POST['event'], $_POST['kind']);
    http_response_code($ok ? 204 : 404);
} catch (Throwable $e) {
    http_response_code(503);
}
