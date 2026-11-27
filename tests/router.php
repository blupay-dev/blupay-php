<?php

declare(strict_types=1);

$method = $_SERVER['REQUEST_METHOD'];
$path = $_SERVER['REQUEST_URI'];
$headers = array_change_key_case(getallheaders(), CASE_LOWER);
$body = file_get_contents('php://input');
file_put_contents((string) getenv('BLUPAY_TEST_REQUESTS'),
    json_encode([$method, $path, $headers, $body], JSON_THROW_ON_ERROR) . PHP_EOL, FILE_APPEND | LOCK_EX);
header('Content-Type: application/json');
header('X-Request-Id: contract-test');
if (str_ends_with($path, '/checkout/select-currency/')) {
    http_response_code(409);
    echo '{"error":true,"number":409,"message":"Refresh checkout"}';
    return;
}
echo '{"error":false,"number":0,"message":{"link":"AbCd1234_-xy","status":"Paid","receivedCurrencyAmount":"0.02","paymentInstructions":null}}';
