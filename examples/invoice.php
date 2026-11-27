<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use BluPay\Sdk\Client;

if ($argc !== 5) {
    fwrite(STDERR, "Usage: php examples/invoice.php AMOUNT CURRENCY ORDER_ID SAVED_ATTEMPT_KEY\n");
    exit(2);
}
$client = new Client((string) getenv('BLUPAY_API_KEY'));
$invoice = $client->createInvoice([
    'currencyAmount' => $argv[1],
    'currencySymbol' => $argv[2],
    'orderId' => $argv[3],
], $argv[4]);
echo json_encode(['link' => $invoice['link'], 'paymentUrl' => $invoice['paymentUrl']], JSON_THROW_ON_ERROR), PHP_EOL;
