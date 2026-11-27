<?php

declare(strict_types=1);

namespace BluPay\Sdk;

final class Webhook
{
    /** Verify the exact request body before returning the event for durable deduplication. */
    public static function verify(
        string $rawBody,
        string $timestamp,
        string $signature,
        string $eventId,
        #[\SensitiveParameter] string $secret,
        ?int $nowMs = null,
    ): array {
        $nowMs ??= (int) floor(microtime(true) * 1000);
        if ($secret === '' || strlen($eventId) < 1 || strlen($eventId) > 255 ||
            !preg_match('/\A[0-9]{10,16}\z/', $timestamp) ||
            !preg_match('/\A[a-f0-9]{64}\z/', $signature) ||
            abs($nowMs - (int) $timestamp) > 300000) {
            throw new ApiException('Invalid or stale BluPay webhook');
        }
        if (!hash_equals(hash_hmac('sha256', $timestamp . $rawBody, $secret), $signature)) {
            throw new ApiException('Invalid BluPay webhook signature');
        }
        try {
            $event = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new ApiException('Invalid BluPay webhook JSON');
        }
        if (($event['event_id'] ?? null) !== $eventId || !is_string($event['event_type'] ?? null)) {
            throw new ApiException('Invalid BluPay webhook event');
        }
        return $event;
    }
}
