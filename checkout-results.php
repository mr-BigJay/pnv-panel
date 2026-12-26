<?php
header('Cache-Control: private, no-store');
header('Content-Type: application/json; charset=utf-8');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' ||
    ($_SERVER['HTTP_X_CHECKOUT_RECEIPT'] ?? '') !== '1' ||
    ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin') !== 'same-origin') {
    http_response_code(403);
    exit;
}
session_start(['read_and_close'=>true]);
$user = $_SESSION['user'] ?? '';
if (!is_string($user) || $user === '' ||
    !hash_equals(hash('sha256',$user), $_SERVER['HTTP_X_CHECKOUT_OWNER'] ?? '')) {
    http_response_code(401);
    exit;
}
require_once __DIR__.'/instant_pay_lib.php';
require_once __DIR__.'/checkout_receipt_lib.php';
try {
    echo json_encode(checkoutMissingResults($user,time()), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $e) {
    http_response_code(503);
}
