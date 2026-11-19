<?php

declare(strict_types=1);

namespace CredPal\Connect;

/**
 * `X-CredPal-Signature: t=<unix seconds>,v1=<hex HMAC-SHA512(secret, "<t>.<raw body>")>`.
 * Pass the raw request body: file_get_contents('php://input').
 */
final class Webhook
{
    public const SIGNATURE_HEADER = 'X-CredPal-Signature';
    public const DEFAULT_TOLERANCE = 300;

    public static function verifySignature(string $rawBody, ?string $header, string $secret, int $tolerance = self::DEFAULT_TOLERANCE, ?int $now = null): bool
    {
        if ($header === null || $header === '' || $secret === '') {
            return false;
        }
        $parts = [];
        foreach (explode(',', $header) as $piece) {
            $kv = explode('=', trim($piece), 2);
            if (count($kv) === 2) {
                $parts[$kv[0]] = $kv[1];
            }
        }
        $t = isset($parts['t']) && ctype_digit($parts['t']) ? (int) $parts['t'] : 0;
        if ($t === 0 || empty($parts['v1']) || abs(($now ?? time()) - $t) > $tolerance) {
            return false;
        }
        $expected = hash_hmac('sha512', $t . '.' . $rawBody, $secret);

        return hash_equals($expected, $parts['v1']);
    }

    /**
     * Verifies and decodes a delivery.
     *
     * @return array<string, mixed> {id, object, type, environment, created, data}
     * @throws SignatureVerificationException
     */
    public static function constructEvent(string $rawBody, ?string $header, string $secret, int $tolerance = self::DEFAULT_TOLERANCE): array
    {
        if (!self::verifySignature($rawBody, $header, $secret, $tolerance)) {
            throw new SignatureVerificationException('The webhook signature could not be verified.');
        }
        $event = json_decode($rawBody, true);
        if (!is_array($event)) {
            throw new SignatureVerificationException('The webhook body is not valid JSON.');
        }

        return $event;
    }
}
