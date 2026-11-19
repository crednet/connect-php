<?php

declare(strict_types=1);

namespace CredPal\Connect\Resources;

final class Orders extends Resource
{
    /** @param array{limit?: int, starting_after?: string} $params */
    public function list(array $params = []): array
    {
        return $this->client->request('GET', '/v1/orders' . self::query($params));
    }

    public function retrieve(string $id): array
    {
        return $this->client->request('GET', '/v1/orders/' . rawurlencode($id));
    }
}
