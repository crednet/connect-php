<?php

declare(strict_types=1);

namespace CredPal\Connect\Tests;

use CredPal\Connect\Client;
use CredPal\Connect\CredPalException;
use CredPal\Connect\Http\TransportException;
use CredPal\Connect\SignatureVerificationException;
use CredPal\Connect\Webhook;
use PHPUnit\Framework\TestCase;

final class ClientTest extends TestCase
{
    private function client(array $responses, string $key = 'sk_sbx_aaaaaaaa.secret'): array
    {
        $t = new FakeTransport($responses);
        return [new Client($key, ['transport' => $t, 'sleep' => static fn () => null]), $t];
    }

    public function testPicksBaseUrlFromKeyAndRefusesPublishableKeys(): void
    {
        [$live, $t] = $this->client([['status' => 200, 'body' => ['object' => 'balance']]], 'sk_live_aaaaaaaa.s');
        $live->payouts->balance();
        self::assertSame('https://api.credpal.com/connect/v1/balance', $t->calls[0]['url']);

        $this->expectException(\InvalidArgumentException::class);
        new Client('pk_sbx_x.y');
    }

    public function testCreatesSessionWithKeyJsonAndIdempotencyKey(): void
    {
        [$c, $t] = $this->client([['status' => 201, 'body' => ['id' => 'cs_sbx_1']]]);
        $s = $c->checkoutSessions->create(['amount' => 5000000, 'reference' => 'order-1'], ['idempotency_key' => 'order-1']);
        self::assertSame('cs_sbx_1', $s['id']);
        self::assertSame('https://sandbox.credpal.com/connect/v1/checkout/sessions', $t->calls[0]['url']);
        self::assertSame('sk_sbx_aaaaaaaa.secret', $t->calls[0]['headers']['x-api-key']);
        self::assertSame('order-1', $t->calls[0]['headers']['idempotency-key']);
        self::assertSame(['amount' => 5000000, 'reference' => 'order-1'], json_decode($t->calls[0]['body'], true));
    }

    public function testRetriesWithTheSameIdempotencyKey(): void
    {
        [$c, $t] = $this->client([new TransportException('reset'), ['status' => 503], ['status' => 201, 'body' => ['id' => 'cs_sbx_2']]]);
        $c->checkoutSessions->create(['amount' => 10000, 'reference' => 'r']);
        self::assertCount(3, $t->calls);
        $keys = array_unique(array_map(static fn ($call) => $call['headers']['idempotency-key'], $t->calls));
        self::assertCount(1, $keys);
        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $keys[0]);
    }

    public function testApiErrorsBecomeCredPalExceptionWithoutRetrying4xx(): void
    {
        [$c, $t] = $this->client([['status' => 400, 'headers' => ['x-request-id' => 'req_1'], 'body' => ['error' => ['type' => 'invalid_request_error', 'code' => 'amount_mismatch', 'message' => 'nope', 'param' => 'amount']]]]);
        try {
            $c->checkoutSessions->create(['amount' => 1, 'reference' => 'r']);
            self::fail('expected an exception');
        } catch (CredPalException $e) {
            self::assertSame('amount_mismatch', $e->getErrorCode());
            self::assertSame('amount', $e->getParam());
            self::assertSame(400, $e->getStatusCode());
            self::assertSame('req_1', $e->getRequestId());
        }
        self::assertCount(1, $t->calls);
    }

    public function testGivesUpAfterRetries(): void
    {
        [$c] = $this->client([new TransportException('x'), new TransportException('x'), new TransportException('x')]);
        $this->expectException(CredPalException::class);
        $c->orders->list(['limit' => 5]);
    }

    public function testRefundsAndPaymentLinks(): void
    {
        [$c, $t] = $this->client([['status' => 201], ['status' => 200], ['status' => 200], ['status' => 200]]);
        $c->refunds->create(['order' => 'ord_1', 'amount' => 1000]);
        $c->paymentLinks->update('plink_sbx_1', ['items' => [['name' => 'Desk', 'quantity' => 1, 'unit_amount' => 100]]]);
        $c->paymentLinks->deactivate('plink_sbx_1');
        $c->orders->list(['limit' => 2, 'starting_after' => null]);
        $paths = array_map(static fn ($x) => $x['method'] . ' ' . str_replace('https://sandbox.credpal.com/connect', '', $x['url']), $t->calls);
        self::assertSame(['POST /v1/refunds', 'PATCH /v1/payment-links/plink_sbx_1', 'DELETE /v1/payment-links/plink_sbx_1', 'GET /v1/orders?limit=2'], $paths);
        self::assertArrayHasKey('idempotency-key', $t->calls[0]['headers']);
    }

    // Produced by credpal-connect's own signer (src/webhooks/webhook-signing.ts).
    private const BODY = '{"id":"evt_sbx_1","object":"event","type":"order.created","environment":"sbx","created":1763560000,"data":{"id":"ord_sbx_1"}}';
    private const SIGNATURE = 't=1763560000,v1=3f2653c16b4a9a94f2cf36e2ddbc3d46d8ae8bc054c2f3e251d14b6a8f53a2af59f2c60e4830fbdee8e9c56700f087e8e06f3ee246ddf8834b46bb1f40ed8e70';

    public function testVerifiesCredPalSignatures(): void
    {
        $at = 1763560000 + 10;
        self::assertTrue(Webhook::verifySignature(self::BODY, self::SIGNATURE, 'whsec_test_secret', 300, $at));
        self::assertFalse(Webhook::verifySignature(self::BODY . ' ', self::SIGNATURE, 'whsec_test_secret', 300, $at));
        self::assertFalse(Webhook::verifySignature(self::BODY, self::SIGNATURE, 'whsec_other', 300, $at));
        self::assertFalse(Webhook::verifySignature(self::BODY, self::SIGNATURE, 'whsec_test_secret', 300, $at + 600));
        self::assertFalse(Webhook::verifySignature(self::BODY, null, 'whsec_test_secret'));
    }

    public function testConstructEventRejectsForgeries(): void
    {
        $this->expectException(SignatureVerificationException::class);
        Webhook::constructEvent(self::BODY, self::SIGNATURE, 'whsec_test_secret'); // the vector's timestamp is too old now
    }
}
