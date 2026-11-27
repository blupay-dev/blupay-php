<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use BluPay\Sdk\ApiException;
use BluPay\Sdk\Client;
use BluPay\Sdk\Webhook;

function check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

$timestamp = '1795770000000';
$body = '{"event_id":"evt_fixture","event_type":"invoice.paid"}';
$signature = hash_hmac('sha256', $timestamp . $body, 'fixture');
check(Webhook::verify($body, $timestamp, $signature, 'evt_fixture', 'fixture', (int) $timestamp)['event_type']
    === 'invoice.paid', 'Webhook verification failed');
foreach ([[$body . ' ', (int) $timestamp], [$body, (int) $timestamp + 300001]] as [$raw, $now]) {
    try {
        Webhook::verify($raw, $timestamp, $signature, 'evt_fixture', 'fixture', $now);
        throw new RuntimeException('Accepted invalid webhook');
    } catch (ApiException) {
    }
}

$socket = stream_socket_server('tcp://127.0.0.1:0');
$address = stream_socket_get_name($socket, false);
fclose($socket);
$requests = tempnam(sys_get_temp_dir(), 'blupay-requests-');
$server = proc_open([PHP_BINARY, '-S', $address, __DIR__ . '/router.php'],
    [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'a'], 2 => ['file', '/dev/null', 'a']],
    $pipes, __DIR__, array_merge(getenv(), ['BLUPAY_TEST_REQUESTS' => $requests]));
check(is_resource($server), 'Could not start loopback fixture');
try {
    $ready = false;
    for ($attempt = 0; $attempt < 40; ++$attempt) {
        $probe = @stream_socket_client('tcp://' . $address, $errno, $error, 0.1);
        if ($probe !== false) {
            fclose($probe);
            $ready = true;
            break;
        }
        usleep(25000);
    }
    check($ready, 'Loopback fixture unavailable');
    $client = new Client('sandbox-fixture', 'http://' . $address . '/api');
    $invoice = ['currencyAmount' => '0.01000001', 'currencySymbol' => 'USD'];
    $link = $client->createInvoice($invoice, 'persisted-key')['link'];
    $client->createInvoice($invoice, 'persisted-key');
    check($client->getInvoice($link)['status'] === 'Paid', 'Unexpected invoice state');
    try {
        $client->selectCurrency($link, 3);
        throw new RuntimeException('Expected a conflict');
    } catch (ApiException $error) {
        check($error->status === 409 && $error->requestId === 'contract-test', 'Invalid API error');
    }
    check($client->getCheckout($link)['paymentInstructions'] === null, 'Expected empty payment instructions');
    check($client->getReceipt($link)['receivedCurrencyAmount'] === '0.02', 'Invalid receipt amount');
    $rows = array_map(static fn(string $row) => json_decode($row, true, 512, JSON_THROW_ON_ERROR),
        file($requests, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
    check(count($rows) === 6, 'Unexpected request count');
    check($rows[0][2]['idempotency-key'] === $rows[1][2]['idempotency-key'] && $rows[0][3] === $rows[1][3],
        'Mismatched replay');
    check($rows[3][1] === '/api/v1/invoices/' . $link . '/checkout/select-currency/' &&
        $rows[3][3] === '{"currencyNetworkId":3}' && !isset($rows[3][2]['idempotency-key']), 'Invalid selection');
} finally {
    fclose($pipes[0]);
    proc_terminate($server);
    proc_close($server);
    unlink($requests);
}
echo "PHP webhook unit and HTTP integration tests passed\n";
