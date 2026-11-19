<?php

declare(strict_types=1);

namespace CredPal\Connect;

use CredPal\Connect\Http\CurlTransport;
use CredPal\Connect\Http\Transport;
use CredPal\Connect\Http\TransportException;
use CredPal\Connect\Resources\CheckoutSessions;
use CredPal\Connect\Resources\Orders;
use CredPal\Connect\Resources\PaymentLinks;
use CredPal\Connect\Resources\Payouts;
use CredPal\Connect\Resources\Refunds;

/**
 * CredPal Connect API client (server-side; secret keys only).
 *
 *   $credpal = new Client(getenv('CREDPAL_SECRET_KEY')); // sk_sbx_… → sandbox, sk_live_… → live
 *   $session = $credpal->checkoutSessions->create(['amount' => 5000000, 'reference' => 'order-1001']);
 */
final class Client
{
    public const VERSION = '0.1.0';
    public const LIVE_BASE_URL = 'https://api.credpal.com/connect';
    public const SANDBOX_BASE_URL = 'https://sandbox.credpal.com/connect';

    public readonly CheckoutSessions $checkoutSessions;
    public readonly Orders $orders;
    public readonly Refunds $refunds;
    public readonly PaymentLinks $paymentLinks;
    public readonly Payouts $payouts;

    private readonly string $baseUrl;
    private readonly int $timeout;
    private readonly int $maxRetries;
    private readonly Transport $transport;
    private readonly string $userAgent;
    /** @var callable(float): void */
    private $sleep;

    /**
     * @param array{base_url?: string, timeout?: int, max_retries?: int, transport?: Transport, app_info?: string, sleep?: callable} $options
     */
    public function __construct(private readonly string $secretKey, array $options = [])
    {
        if (!preg_match('/^sk_(live|sbx)_/', $secretKey)) {
            throw new \InvalidArgumentException('CredPal: pass your secret key (sk_live_… or sk_sbx_…). Publishable keys (pk_) belong in the browser.');
        }
        $this->baseUrl = rtrim($options['base_url'] ?? (str_starts_with($secretKey, 'sk_live_') ? self::LIVE_BASE_URL : self::SANDBOX_BASE_URL), '/');
        $this->timeout = $options['timeout'] ?? 30;
        $this->maxRetries = $options['max_retries'] ?? 2;
        $this->transport = $options['transport'] ?? new CurlTransport();
        $this->userAgent = 'credpal-connect-php/' . self::VERSION . (isset($options['app_info']) ? ' ' . $options['app_info'] : '');
        $this->sleep = $options['sleep'] ?? static fn (float $seconds) => usleep((int) ($seconds * 1_000_000));

        $this->checkoutSessions = new CheckoutSessions($this);
        $this->orders = new Orders($this);
        $this->refunds = new Refunds($this);
        $this->paymentLinks = new PaymentLinks($this);
        $this->payouts = new Payouts($this);
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array{idempotency_key?: string} $opts
     * @return array<string, mixed>
     * @throws CredPalException
     */
    public function request(string $method, string $path, ?array $body = null, array $opts = []): array
    {
        // One key for every attempt, so a retried create can't happen twice.
        $idempotencyKey = $opts['idempotency_key']
            ?? ($method === 'POST' && preg_match('#/(checkout/sessions|refunds)$#', $path) ? self::uuid() : null);
        $headers = [
            'x-api-key' => $this->secretKey,
            'accept' => 'application/json',
            'user-agent' => $this->userAgent,
            'x-connect-client' => $this->userAgent,
        ];
        if ($body !== null) {
            $headers['content-type'] = 'application/json';
        }
        if ($idempotencyKey !== null) {
            $headers['idempotency-key'] = $idempotencyKey;
        }
        $payload = $body !== null ? json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) : null;

        for ($attempt = 0; ; $attempt++) {
            try {
                $res = $this->transport->send($method, $this->baseUrl . $path, $headers, $payload, $this->timeout);
            } catch (TransportException $e) {
                if ($attempt < $this->maxRetries) {
                    ($this->sleep)(self::backoff($attempt + 1, null));
                    continue;
                }
                throw new CredPalException($e->getMessage(), 'api_connection_error', 'network_error', 0);
            }
            if (($res['status'] === 429 || $res['status'] >= 500) && $attempt < $this->maxRetries) {
                ($this->sleep)(self::backoff($attempt + 1, $res['headers']['retry-after'] ?? null));
                continue;
            }
            $json = $res['body'] !== '' ? json_decode($res['body'], true) : [];
            if ($res['status'] >= 400) {
                $error = is_array($json) ? ($json['error'] ?? []) : [];
                throw new CredPalException(
                    (string) ($error['message'] ?? "CredPal returned HTTP {$res['status']}."),
                    (string) ($error['type'] ?? 'api_error'),
                    (string) ($error['code'] ?? 'http_' . $res['status']),
                    $res['status'],
                    isset($error['param']) ? (string) $error['param'] : null,
                    $res['headers']['x-request-id'] ?? null,
                );
            }

            return is_array($json) ? $json : [];
        }
    }

    private static function backoff(int $attempt, ?string $retryAfter): float
    {
        if ($retryAfter !== null && is_numeric($retryAfter) && (float) $retryAfter >= 0) {
            return min((float) $retryAfter, 30.0);
        }

        return min(0.5 * 2 ** ($attempt - 1), 4.0) + mt_rand(0, 100) / 1000;
    }

    private static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
