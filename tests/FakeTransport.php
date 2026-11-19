<?php

declare(strict_types=1);

namespace CredPal\Connect\Tests;

use CredPal\Connect\Http\Transport;
use CredPal\Connect\Http\TransportException;

final class FakeTransport implements Transport
{
    /** @var list<array{method: string, url: string, headers: array<string, string>, body: ?string}> */
    public array $calls = [];

    /** @param list<array{status: int, body?: mixed, headers?: array<string, string>}|\Throwable> $responses */
    public function __construct(private array $responses)
    {
    }

    public function send(string $method, string $url, array $headers, ?string $body, int $timeoutSeconds): array
    {
        $this->calls[] = compact('method', 'url', 'headers', 'body');
        $next = array_shift($this->responses) ?? ['status' => 200, 'body' => []];
        if ($next instanceof \Throwable) {
            throw $next;
        }

        return ['status' => $next['status'], 'headers' => $next['headers'] ?? [], 'body' => json_encode($next['body'] ?? [])];
    }
}
