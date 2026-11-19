<?php

declare(strict_types=1);

namespace CredPal\Connect\Http;

/** Sends one HTTP request. Swap in your own (e.g. for tests or a proxy). */
interface Transport
{
    /**
     * @param array<string, string> $headers
     * @return array{status: int, headers: array<string, string>, body: string}
     * @throws TransportException on network failure
     */
    public function send(string $method, string $url, array $headers, ?string $body, int $timeoutSeconds): array;
}
