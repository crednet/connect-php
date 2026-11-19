<?php

declare(strict_types=1);

namespace CredPal\Connect\Resources;

final class PaymentLinks extends Resource
{
    /** @param array<string, mixed> $params name, items, fees, discounts, usage, max_uses, expires_at, customer, redirect_url, metadata */
    public function create(array $params): array
    {
        return $this->client->request('POST', '/v1/payment-links', $params);
    }

    /** @param array{status?: string, limit?: int} $params */
    public function list(array $params = []): array
    {
        return $this->client->request('GET', '/v1/payment-links' . self::query($params));
    }

    public function retrieve(string $id): array
    {
        return $this->client->request('GET', '/v1/payment-links/' . rawurlencode($id));
    }

    /** Changing items, fees or discounts creates a new version at the same URL. */
    public function update(string $id, array $params): array
    {
        return $this->client->request('PATCH', '/v1/payment-links/' . rawurlencode($id), $params);
    }

    public function deactivate(string $id): array
    {
        return $this->client->request('DELETE', '/v1/payment-links/' . rawurlencode($id));
    }
}
