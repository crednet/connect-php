<?php

declare(strict_types=1);

namespace CredPal\Connect\Resources;

use CredPal\Connect\Client;

abstract class Resource
{
    public function __construct(protected readonly Client $client)
    {
    }

    /** @param array<string, scalar|null> $params */
    protected static function query(array $params): string
    {
        $params = array_filter($params, static fn ($v) => $v !== null && $v !== '');

        return $params ? '?' . http_build_query($params) : '';
    }
}
