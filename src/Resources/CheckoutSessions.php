<?php

declare(strict_types=1);

namespace CredPal\Connect\Resources;

final class CheckoutSessions extends Resource
{
    /**
     * @param array<string, mixed> $params amount (kobo), reference, items, customer, redirect_url, cancel_url, metadata, expires_in_minutes, recovery_enabled
     * @param array{idempotency_key?: string} $opts
     * @return array<string, mixed> includes url and client_secret (shown once)
     */
    public function create(array $params, array $opts = []): array
    {
        return $this->client->request('POST', '/v1/checkout/sessions', $params, $opts);
    }

    /** @return array<string, mixed> */
    public function retrieve(string $id): array
    {
        return $this->client->request('GET', '/v1/checkout/sessions/' . rawurlencode($id));
    }

    /** @return array<string, mixed> */
    public function expire(string $id): array
    {
        return $this->client->request('POST', '/v1/checkout/sessions/' . rawurlencode($id) . '/expire');
    }
}
