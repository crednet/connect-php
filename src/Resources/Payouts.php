<?php

declare(strict_types=1);

namespace CredPal\Connect\Resources;

final class Payouts extends Resource
{
    /** What CredPal owes you and hasn't paid out yet (kobo). */
    public function balance(): array
    {
        return $this->client->request('GET', '/v1/balance');
    }

    public function list(): array
    {
        return $this->client->request('GET', '/v1/payouts');
    }

    public function retrieve(string $id): array
    {
        return $this->client->request('GET', '/v1/payouts/' . rawurlencode($id));
    }
}
