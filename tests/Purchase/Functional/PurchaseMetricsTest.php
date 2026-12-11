<?php

declare(strict_types=1);

namespace App\Tests\Purchase\Functional;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PurchaseMetricsTest extends WebTestCase
{
    public function testScalarMetricsReturnKnownValues(): void
    {
        $client = static::createClient();
        $this->seed();

        $client->request('GET', '/purchases/metrics');

        $this->assertResponseStatusCodeSame(200);
        $this->assertSame([
            'purchasesCount' => 3,
            'totalNetAmount' => '141.00',
            'averageNetAmount' => '47.00',
            'totalDiscountAmount' => '9.00',
            'averageDiscountAmount' => '3.00',
            'totalProductsAmount' => '150.00',
            'averageProductUnitPrice' => '20.00',
        ], json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR));
    }

    public function testFilteredPeriodReturnsOnlyTheSlice(): void
    {
        $client = static::createClient();
        $this->seed();

        $client->request('GET', '/purchases/metrics', [
            'from' => '2026-12-10T00:00:00',
            'to' => '2026-12-10T23:59:59',
        ]);

        $this->assertResponseStatusCodeSame(200);

        $payload = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(1, $payload['purchasesCount']);
        $this->assertSame('36.00', $payload['totalNetAmount']);
    }

    public function testInvalidPeriodReturns422(): void
    {
        $client = static::createClient();

        $client->request('GET', '/purchases/metrics', [
            'from' => '2026-02-30',
            'to' => '2026-12-10',
        ]);

        $this->assertResponseStatusCodeSame(422);
        $payload = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('invalid_query', $payload['error']);
        $this->assertArrayHasKey('from', $payload['details']);

        $client->request('GET', '/purchases/metrics', ['from' => '2026-12-01']);
        $this->assertResponseStatusCodeSame(422);
    }

    public function testIncompletePeriodReturns422(): void
    {
        $client = static::createClient();

        // "from" without "to".
        $client->request('GET', '/purchases/metrics', ['from' => '2026-12-01']);
        $this->assertResponseStatusCodeSame(422);
        $payload = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('invalid_query', $payload['error']);
        $this->assertArrayHasKey('from', $payload['details']);

        // "to" without "from".
        $client->request('GET', '/purchases/metrics', ['to' => '2026-12-31']);
        $this->assertResponseStatusCodeSame(422);
        $payload = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('invalid_query', $payload['error']);
        $this->assertArrayHasKey('to', $payload['details']);
    }

    public function testInvertedPeriodReturns422(): void
    {
        $client = static::createClient();

        $client->request('GET', '/purchases/metrics', [
            'from' => '2026-12-31',
            'to' => '2026-12-01',
        ]);

        $this->assertResponseStatusCodeSame(422);
        $payload = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('invalid_query', $payload['error']);
        $this->assertArrayHasKey('from', $payload['details']);
    }

    private function seed(): void
    {
        /** @var Connection $connection */
        $connection = static::getContainer()->get('doctrine.orm.entity_manager')->getConnection();
        $connection->executeStatement('TRUNCATE purchase_items, purchases, products, customers CASCADE');

        $now = date('Y-m-d H:i:s');
        $customerA = $this->uuid();
        $customerB = $this->uuid();
        $connection->executeStatement(
            'INSERT INTO customers (id, name, email, document, created_at) VALUES (?, ?, ?, ?, ?), (?, ?, ?, ?, ?)',
            [$customerA, 'Customer A', 'a@example.com', '11111111111', $now, $customerB, 'Customer B', 'b@example.com', '22222222222', $now],
        );

        $product1 = $this->uuid();
        $product2 = $this->uuid();
        $connection->executeStatement(
            'INSERT INTO products (id, name, created_at) VALUES (?, ?, ?), (?, ?, ?)',
            [$product1, 'Product 1', $now, $product2, 'Product 2', $now],
        );

        $this->purchase($connection, 'METRICS-A', $customerA, '2026-12-01 10:00:00', '50.00', '5.00', '45.00', [
            [$product1, 2, '10.00', '20.00'],
            [$product2, 1, '30.00', '30.00'],
        ]);
        $this->purchase($connection, 'METRICS-B', $customerA, '2026-12-10 10:00:00', '40.00', '4.00', '36.00', [
            [$product1, 1, '10.00', '10.00'],
            [$product2, 1, '30.00', '30.00'],
        ]);
        $this->purchase($connection, 'METRICS-C', $customerB, '2026-12-20 10:00:00', '60.00', '0.00', '60.00', [
            [$product1, 3, '20.00', '60.00'],
        ]);
    }

    /**
     * @param list<array{0: string, 1: int, 2: string, 3: string}> $items
     */
    private function purchase(Connection $connection, string $reference, string $customerId, string $purchasedAt, string $gross, string $discount, string $net, array $items): void
    {
        $purchaseId = $this->uuid();

        $connection->executeStatement(
            'INSERT INTO purchases (id, reference_code, customer_id, purchased_at, gross_amount, discount_amount, net_amount, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$purchaseId, $reference, $customerId, $purchasedAt, $gross, $discount, $net, $purchasedAt],
        );

        foreach ($items as [$productId, $quantity, $unitPrice, $lineTotal]) {
            $connection->executeStatement(
                'INSERT INTO purchase_items (id, purchase_id, product_id, quantity, unit_price, line_total)
                 VALUES (?, ?, ?, ?, ?, ?)',
                [$this->uuid(), $purchaseId, $productId, $quantity, $unitPrice, $lineTotal],
            );
        }
    }

    private function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);
        $hex = bin2hex($bytes);

        return sprintf('%s-%s-%s-%s-%s', substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20, 12));
    }
}
