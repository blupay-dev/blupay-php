<?php

declare(strict_types=1);

namespace BluPay\Sdk;

final class Client
{
    private const MAX_RESPONSE = 4 * 1024 * 1024;
    private readonly string $apiKey;
    private readonly string $baseUrl;

    public function __construct(
        #[\SensitiveParameter] string $apiKey,
        string $baseUrl = 'https://blupay.me/api',
        private readonly int $timeoutMs = 10000,
    ) {
        $this->apiKey = self::header($apiKey);
        $url = parse_url($baseUrl);
        $loopback = in_array($url['host'] ?? '', ['127.0.0.1', '[::1]', 'localhost'], true);
        $scheme = $url['scheme'] ?? '';
        if (!$url || empty($url['host']) || isset($url['user']) || isset($url['pass']) ||
            isset($url['query']) || isset($url['fragment']) ||
            ($scheme !== 'https' && !($loopback && $scheme === 'http'))) {
            throw new \InvalidArgumentException('API base URL must use HTTPS (HTTP is allowed on loopback)');
        }
        if ($this->timeoutMs < 1 || $this->timeoutMs > 120000) {
            throw new \InvalidArgumentException('Timeout must be between 1 and 120000 ms');
        }
        $this->baseUrl = rtrim($baseUrl, '/');
    }

    public function createInvoice(array $invoice, string $idempotencyKey): array
    {
        if (!is_string($invoice['currencyAmount'] ?? null)) {
            throw new \InvalidArgumentException('currencyAmount must be a decimal string');
        }
        return $this->request('POST', '/v1/invoices/', $invoice, self::header($idempotencyKey));
    }

    public function getInvoice(string $link): array
    {
        return $this->request('GET', self::invoice($link));
    }

    public function getReceipt(string $link): array
    {
        return $this->request('GET', self::invoice($link) . 'received/');
    }

    public function getCheckout(string $link): array
    {
        return $this->request('GET', self::invoice($link) . 'checkout/');
    }

    public function selectCurrency(string $link, int $currencyNetworkId): array
    {
        if ($currencyNetworkId < 1 || $currencyNetworkId > 2147483647) {
            throw new \InvalidArgumentException('Invalid currencyNetworkId');
        }
        return $this->request('POST', self::invoice($link) . 'checkout/select-currency/', [
            'currencyNetworkId' => $currencyNetworkId,
        ]);
    }

    private static function header(#[\SensitiveParameter] string $value): string
    {
        if (!preg_match('/\A[\x21-\x7e]{1,255}\z/', $value)) {
            throw new \InvalidArgumentException('Expected a non-empty ASCII header value');
        }
        return $value;
    }

    private static function invoice(string $link): string
    {
        if (!preg_match('/\A[A-Za-z0-9_-]{12}\z/', $link)) {
            throw new \InvalidArgumentException('Invalid invoice link');
        }
        return '/v1/invoices/' . $link . '/';
    }

    private function request(string $method, string $path, ?array $body = null, ?string $key = null): array
    {
        $headers = ['Accept: application/json', 'X-API-Key: ' . $this->apiKey];
        $options = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_TIMEOUT_MS => $this->timeoutMs,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        ];
        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = json_encode($body, JSON_THROW_ON_ERROR);
            $headers[] = 'Content-Type: application/json';
        }
        if ($key !== null) {
            $headers[] = 'Idempotency-Key: ' . $key;
        }
        $options[CURLOPT_HTTPHEADER] = $headers;
        $raw = '';
        $requestId = null;
        $options[CURLOPT_HEADERFUNCTION] = static function ($handle, string $line) use (&$requestId): int {
            if (stripos($line, 'X-Request-Id:') === 0) {
                $requestId = trim(substr($line, strlen('X-Request-Id:')));
            }
            return strlen($line);
        };
        $options[CURLOPT_WRITEFUNCTION] = static function ($handle, string $chunk) use (&$raw): int {
            if (strlen($raw) + strlen($chunk) > self::MAX_RESPONSE) {
                return 0;
            }
            $raw .= $chunk;
            return strlen($chunk);
        };
        $handle = curl_init($this->baseUrl . $path);
        if ($handle === false || !curl_setopt_array($handle, $options)) {
            throw new ApiException('Could not initialize BluPay transport');
        }
        $ok = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        unset($handle);
        if ($status >= 300) {
            throw new ApiException('BluPay returned HTTP ' . $status, $status, $requestId);
        }
        if ($ok === false || $status < 200) {
            throw new ApiException('BluPay request failed, timed out, or exceeded the response limit',
                $status ?: null, $requestId);
        }
        try {
            $result = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new ApiException('Invalid BluPay JSON response', $status, $requestId);
        }
        if (($result['error'] ?? null) !== false || ($result['number'] ?? null) !== 0 ||
            !is_array($result['message'] ?? null)) {
            throw new ApiException('Invalid BluPay response envelope', $status, $requestId);
        }
        return $result['message'];
    }
}
