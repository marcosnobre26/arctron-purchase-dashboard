<?php

declare(strict_types=1);

namespace App\Tests\Purchase\Functional;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ListPurchasesTest extends WebTestCase
{
    public function testFilterByReferenceCode(): void
    {
        $this->assertCodes(['/purchases?referenceCode=REF-LIST-1'], ['REF-LIST-1']);
    }

    public function testFilterByCustomerName(): void
    {
        $this->assertCodes(['/purchases?customerName=ALI'], ['REF-LIST-3', 'REF-LIST-1']);
    }

    public function testFilterByCustomerEmail(): void
    {
        $this->assertCodes(['/purchases?customerEmail=bob@example.com'], ['REF-LIST-2']);
    }

    public function testFilterByCustomerDocument(): void
    {
        $this->assertCodes(['/purchases?customerDocument=11111111111'], ['REF-LIST-3', 'REF-LIST-1']);
    }

    public function testFilterByPeriod(): void
    {
        $this->assertCodes(['/purchases?from=2026-12-05&to=2026-12-15'], ['REF-LIST-2']);
    }

    public function testFilterByAmountRange(): void
    {
        $this->assertCodes(['/purchases?minAmount=20&maxAmount=30'], ['REF-LIST-2', 'REF-LIST-1']);
    }

    public function testTwoFiltersCombined(): void
    {
        $this->assertCodes(['/purchases?customerEmail=alice@example.com&minAmount=30'], ['REF-LIST-3']);
    }

    public function testFilterBySingleDayCoversTheWholeDay(): void
    {
        $this->assertCodes(['/purchases?from=2026-12-10&to=2026-12-10'], ['REF-LIST-2']);
    }

    public function testFilterWithExplicitTimeIsExact(): void
    {
        $this->assertCodes(['/purchases?from=2026-12-10T00:00:00&to=2026-12-10T00:00:00'], []);
    }

    public function testPagination(): void
    {
        $client = static::createClient();
        $this->seed();

        $client->request('GET', '/purchases?limit=2');
        $this->assertResponseStatusCodeSame(200);
        $payload = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(3, $payload['total']);
        $this->assertSame(2, count($payload['items']));
        $this->assertSame(2, $payload['limit']);

        $client->request('GET', '/purchases?limit=2&offset=2');
        $this->assertResponseStatusCodeSame(200);
        $payload = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(3, $payload['total']);
        $this->assertSame(1, count($payload['items']));
    }

    public function testInvertedAmountRangeReturns422(): void
    {
        $client = static::createClient();
        $this->seed();

        $client->request('GET', '/purchases', ['minAmount' => '50.00', 'maxAmount' => '10.00']);

        $this->assertResponseStatusCodeSame(422);
        $payload = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('invalid_query', $payload['error']);
        $this->assertArrayHasKey('minAmount', $payload['details']);
    }

    /**
     * @param list<string> $expectedCodes
     */
    private function assertCodes(array $urls, array $expectedCodes): void
    {
        $client = static::createClient();
        $this->seed();

        $client->request('GET', $urls[0]);

        $this->assertResponseStatusCodeSame(200);
        $payload = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($expectedCodes, $this->codes($payload));
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return list<string>
     */
    private function codes(array $payload): array
    {
        return array_map(static fn (array $item): string => $item['referenceCode'], $payload['items']);
    }

    private function seed(): void
    {
        $connection = $this->connection();
        $connection->executeStatement('TRUNCATE purchase_items, purchases, products, customers CASCADE');

        $now = date('Y-m-d H:i:s');

        $alice = $this->uuid();
        $bob = $this->uuid();
        $connection->executeStatement(
            'INSERT INTO customers (id, name, email, document, created_at) VALUES (?, ?, ?, ?, ?), (?, ?, ?, ?, ?)',
            [$alice, 'Alice', 'alice@example.com', '11111111111', $now, $bob, 'Bob', 'bob@example.com', '22222222222', $now],
        );

        $caneta = $this->uuid();
        $caderno = $this->uuid();
        $connection->executeStatement(
            'INSERT INTO products (id, name, created_at) VALUES (?, ?, ?), (?, ?, ?)',
            [$caneta, 'Caneta', $now, $caderno, 'Caderno', $now],
        );

        $this->purchase($connection, 'REF-LIST-1', $alice, '2026-12-01 10:00:00', '20.00', '0.00', '20.00', [[$caneta, 2, '10.00', '20.00']]);
        $this->purchase($connection, 'REF-LIST-2', $bob, '2026-12-10 10:00:00', '30.00', '5.00', '25.00', [[$caderno, 1, '30.00', '30.00']]);
        $this->purchase($connection, 'REF-LIST-3', $alice, '2026-12-20 10:00:00', '40.00', '0.00', '40.00', [[$caneta, 1, '40.00', '40.00']]);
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

    private function connection(): Connection
    {
        /** @var Connection $connection */
        $connection = static::getContainer()->get('doctrine.orm.entity_manager')->getConnection();

        return $connection;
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
