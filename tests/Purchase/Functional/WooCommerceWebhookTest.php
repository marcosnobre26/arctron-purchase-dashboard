<?php

declare(strict_types=1);

namespace App\Tests\Purchase\Functional;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class WooCommerceWebhookTest extends WebTestCase
{
    public function testValidSignatureCreatesPurchase(): void
    {
        $client = static::createClient();
        $this->reset();

        $body = $this->fixture();
        $client->request('POST', '/integrations/woocommerce/orders', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X-WC-Webhook-Signature' => $this->signature($body),
        ], $body);

        $this->assertResponseStatusCodeSame(201);

        $row = $this->connection()->fetchAssociative(
            'SELECT reference_code, gross_amount, discount_amount, net_amount, notes FROM purchases WHERE reference_code = ?',
            ['WC-123'],
        );

        $this->assertSame('WC-123', $row['reference_code']);
        $this->assertSame('90.00', $row['gross_amount']);
        $this->assertSame('9.00', $row['discount_amount']);
        $this->assertSame('81.00', $row['net_amount']);
        $this->assertSame('Produto enviado por SEDEX', $row['notes']);
    }

    public function testLineSubtotalNotDivisibleByQuantityKeepsEveryCent(): void
    {
        $client = static::createClient();
        $this->reset();

        $payload = json_decode($this->fixture(), true, flags: JSON_THROW_ON_ERROR);
        $payload['discount_total'] = '10.00';
        $payload['line_items'] = [[
            'id' => 13,
            'name' => 'Agenda',
            'quantity' => 3,
            'subtotal' => '100.00',
            'total' => '90.00',
            'price' => 30,
        ]];
        $body = (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        $client->request('POST', '/integrations/woocommerce/orders', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X-WC-Webhook-Signature' => $this->signature($body),
        ], $body);

        $this->assertResponseStatusCodeSame(201);

        $row = $this->connection()->fetchAssociative(
            'SELECT p.gross_amount, p.discount_amount, p.net_amount, i.unit_price, i.line_total
               FROM purchases p JOIN purchase_items i ON i.purchase_id = p.id
              WHERE p.reference_code = ?',
            ['WC-123'],
        );

        $this->assertSame('100.00', $row['gross_amount']);
        $this->assertSame('10.00', $row['discount_amount']);
        $this->assertSame('90.00', $row['net_amount']);
        $this->assertSame('33.33', $row['unit_price']);
        $this->assertSame('100.00', $row['line_total']);
    }

    public function testInvalidSignatureReturns401AndCreatesNothing(): void
    {
        $client = static::createClient();
        $this->reset();

        $body = $this->fixture();
        $client->request('POST', '/integrations/woocommerce/orders', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X-WC-Webhook-Signature' => $this->signature($body.'tampered'),
        ], $body);

        $this->assertResponseStatusCodeSame(401);

        $count = (int) $this->connection()->fetchOne(
            'SELECT COUNT(*) FROM purchases WHERE reference_code = ?',
            ['WC-123'],
        );
        $this->assertSame(0, $count);
    }

    public function testMissingSignatureReturns401(): void
    {
        $client = static::createClient();
        $this->reset();

        $client->request('POST', '/integrations/woocommerce/orders', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], $this->fixture());

        $this->assertResponseStatusCodeSame(401);
    }

    public function testResendSameOrderReturns200AndKeepsOnePurchase(): void
    {
        $client = static::createClient();
        $this->reset();

        $body = $this->fixture();
        $server = [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X-WC-Webhook-Signature' => $this->signature($body),
        ];

        $client->request('POST', '/integrations/woocommerce/orders', [], [], $server, $body);
        $this->assertResponseStatusCodeSame(201);

        $client->request('POST', '/integrations/woocommerce/orders', [], [], $server, $body);
        $this->assertResponseStatusCodeSame(200);

        $count = (int) $this->connection()->fetchOne(
            'SELECT COUNT(*) FROM purchases WHERE reference_code = ?',
            ['WC-123'],
        );
        $this->assertSame(1, $count);
    }

    public function testOrderWithoutCpfResolvesCustomerByEmail(): void
    {
        $client = static::createClient();
        $this->reset();

        $payload = json_decode($this->fixture(), true, flags: JSON_THROW_ON_ERROR);
        $payload['meta_data'] = [];
        $body = (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        $client->request('POST', '/integrations/woocommerce/orders', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X-WC-Webhook-Signature' => $this->signature($body),
        ], $body);

        $this->assertResponseStatusCodeSame(201);

        $this->assertSame(1, (int) $this->connection()->fetchOne(
            'SELECT COUNT(*) FROM customers WHERE email = ?',
            ['fulano@example.com'],
        ));

        $document = $this->connection()->fetchOne(
            'SELECT document FROM customers WHERE email = ?',
            ['fulano@example.com'],
        );
        $this->assertNull($document);

        // GET /purchases must serialize the missing document as null, not "".
        $client->request('GET', '/purchases', ['customerEmail' => 'fulano@example.com']);
        $this->assertResponseStatusCodeSame(200);
        $list = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertNull($list['items'][0]['customer']['document']);
    }

    private function reset(): void
    {
        $this->connection()->executeStatement('TRUNCATE purchase_items, purchases, products, customers CASCADE');
    }

    private function fixture(): string
    {
        $content = file_get_contents(__DIR__.'/../../fixtures/woocommerce_order.json');

        return false === $content ? '' : $content;
    }

    private function signature(string $body): string
    {
        return base64_encode(hash_hmac('sha256', $body, $this->secret(), true));
    }

    private function secret(): string
    {
        return (string) static::getContainer()->getParameter('woocommerce.webhook_secret');
    }

    private function connection(): Connection
    {
        /** @var Connection $connection */
        $connection = static::getContainer()->get('doctrine.orm.entity_manager')->getConnection();

        return $connection;
    }
}
