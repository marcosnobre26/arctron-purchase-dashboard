<?php

declare(strict_types=1);

namespace App\Tests\Purchase\Integration;

use App\Purchase\Application\Query\CustomerPurchaseMetric;
use App\Purchase\Application\Query\ProductPurchaseMetric;
use App\Purchase\Infrastructure\Persistence\Dbal\PurchaseMetricsQuery;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class PurchaseMetricsQueryTest extends KernelTestCase
{
    private Connection $connection;
    private PurchaseMetricsQuery $query;

    protected function setUp(): void
    {
        self::bootKernel();

        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        $this->connection = $entityManager->getConnection();
        $this->connection->executeStatement('TRUNCATE purchase_items, purchases, products, customers CASCADE');

        $this->query = new PurchaseMetricsQuery($this->connection);

        $this->seed();
    }

    public function testScalarMetricsReadTheirOwnColumns(): void
    {
        self::assertSame(3, $this->query->countPurchases());
        self::assertSame('141.00', $this->query->totalNetAmount());
        self::assertSame('47.00', $this->query->averageNetAmount());
        self::assertSame('9.00', $this->query->totalDiscountAmount());
        self::assertSame('3.00', $this->query->averageDiscountAmount());
        self::assertSame('150.00', $this->query->totalProductsAmount());
        self::assertSame('20.00', $this->query->averageProductUnitPrice());
    }

    public function testMetricsGroupedByCustomer(): void
    {
        $totals = $this->customerMap($this->query->totalNetAmountByCustomer());
        self::assertSame('81.00', $totals['Customer A']);
        self::assertSame('60.00', $totals['Customer B']);

        $averages = $this->customerMap($this->query->averageNetAmountByCustomer());
        self::assertSame('40.50', $averages['Customer A']);
        self::assertSame('60.00', $averages['Customer B']);
    }

    public function testMetricsGroupedByProduct(): void
    {
        $totals = $this->productMap($this->query->totalProductsAmountByProduct());
        self::assertSame('90.00', $totals['Product 1']);
        self::assertSame('60.00', $totals['Product 2']);

        $averages = $this->productMap($this->query->averageProductsAmountByProduct());
        self::assertSame('30.00', $averages['Product 1']);
        self::assertSame('30.00', $averages['Product 2']);
    }

    public function testDateRangeFilter(): void
    {
        $from = new \DateTimeImmutable('2026-12-10 00:00:00');
        $to = new \DateTimeImmutable('2026-12-10 23:59:59');

        self::assertSame(1, $this->query->countPurchases($from, $to));
        self::assertSame('36.00', $this->query->totalNetAmount($from, $to));
    }

    private function seed(): void
    {
        $now = date('Y-m-d H:i:s');

        $customerA = $this->uuid();
        $customerB = $this->uuid();
        $this->connection->executeStatement(
            'INSERT INTO customers (id, name, email, document, created_at) VALUES (?, ?, ?, ?, ?), (?, ?, ?, ?, ?)',
            [
                $customerA, 'Customer A', 'a@example.com', '11111111111', $now,
                $customerB, 'Customer B', 'b@example.com', '22222222222', $now,
            ],
        );

        $product1 = $this->uuid();
        $product2 = $this->uuid();
        $this->connection->executeStatement(
            'INSERT INTO products (id, name, created_at) VALUES (?, ?, ?), (?, ?, ?)',
            [$product1, 'Product 1', $now, $product2, 'Product 2', $now],
        );

        $this->purchase('METRICS-A', $customerA, '2026-12-01 10:00:00', '50.00', '5.00', '45.00', [
            [$product1, 2, '10.00', '20.00'],
            [$product2, 1, '30.00', '30.00'],
        ]);
        $this->purchase('METRICS-B', $customerA, '2026-12-10 10:00:00', '40.00', '4.00', '36.00', [
            [$product1, 1, '10.00', '10.00'],
            [$product2, 1, '30.00', '30.00'],
        ]);
        $this->purchase('METRICS-C', $customerB, '2026-12-20 10:00:00', '60.00', '0.00', '60.00', [
            [$product1, 3, '20.00', '60.00'],
        ]);
    }

    /**
     * @param list<array{0: string, 1: int, 2: string, 3: string}> $items
     */
    private function purchase(
        string $reference,
        string $customerId,
        string $purchasedAt,
        string $gross,
        string $discount,
        string $net,
        array $items,
    ): void {
        $purchaseId = $this->uuid();

        $this->connection->executeStatement(
            'INSERT INTO purchases (id, reference_code, customer_id, purchased_at, gross_amount, discount_amount, net_amount, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$purchaseId, $reference, $customerId, $purchasedAt, $gross, $discount, $net, $purchasedAt],
        );

        foreach ($items as [$productId, $quantity, $unitPrice, $lineTotal]) {
            $this->connection->executeStatement(
                'INSERT INTO purchase_items (id, purchase_id, product_id, quantity, unit_price, line_total)
                 VALUES (?, ?, ?, ?, ?, ?)',
                [$this->uuid(), $purchaseId, $productId, $quantity, $unitPrice, $lineTotal],
            );
        }
    }

    /**
     * @param list<CustomerPurchaseMetric> $rows
     *
     * @return array<string, string>
     */
    private function customerMap(array $rows): array
    {
        $map = [];
        foreach ($rows as $row) {
            $map[$row->customerName] = $row->amount;
        }

        return $map;
    }

    /**
     * @param list<ProductPurchaseMetric> $rows
     *
     * @return array<string, string>
     */
    private function productMap(array $rows): array
    {
        $map = [];
        foreach ($rows as $row) {
            $map[$row->productName] = $row->amount;
        }

        return $map;
    }

    private function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);
        $hex = bin2hex($bytes);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12),
        );
    }
}
