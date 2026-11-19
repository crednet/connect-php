<?php

declare(strict_types=1);

namespace CredPal\Connect\Resources;

final class Refunds extends Resource
{
    /**
     * @param array{order: string, amount?: int, reason?: string} $params amount in kobo; omit to refund everything left
     * @param array{idempotency_key?: string} $opts
     */
    public function create(array $params, array $opts = []): array
    {
        return $this->client->request('POST', '/v1/refunds', $params, $opts);
    }

    /** @param array{order?: string} $params */
    public function list(array $params = []): array
    {
        return $this->client->request('GET', '/v1/refunds' . self::query($params));
    }

    public function retrieve(string $id): array
    {
        return $this->client->request('GET', '/v1/refunds/' . rawurlencode($id));
    }
}
