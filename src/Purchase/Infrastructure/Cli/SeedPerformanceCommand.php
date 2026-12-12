<?php

declare(strict_types=1);

namespace App\Purchase\Infrastructure\Cli;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'app:seed-performance',
    description: 'Seeds deterministic purchase data for the EXPLAIN benchmark.',
)]
final class SeedPerformanceCommand extends Command
{
    private const BATCH = 5000;

    private int $customers;
    private int $products;
    private int $purchases;
    private int $itemsPerPurchase;
    private int $days;

    public function __construct(
        private readonly Connection $connection,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('customers', null, InputOption::VALUE_REQUIRED, 'Number of customers to seed.', '1000')
            ->addOption('products', null, InputOption::VALUE_REQUIRED, 'Number of products to seed.', '1000')
            ->addOption('purchases', null, InputOption::VALUE_REQUIRED, 'Number of purchases to seed.', '50000')
            ->addOption('items-per-purchase', null, InputOption::VALUE_REQUIRED, 'Items per purchase.', '4')
            ->addOption('days', null, InputOption::VALUE_REQUIRED, 'Number of days to spread purchases over.', '365');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->customers = $this->positiveIntOption($input, 'customers');
        $this->products = $this->positiveIntOption($input, 'products');
        $this->purchases = $this->positiveIntOption($input, 'purchases');
        $this->itemsPerPurchase = $this->positiveIntOption($input, 'items-per-purchase');
        $this->days = $this->positiveIntOption($input, 'days');

        if ($this->customers < 1 || $this->products < 1 || $this->purchases < 1 || $this->itemsPerPurchase < 1 || $this->days < 1) {
            $output->writeln('<error>All options must be positive integers.</error>');

            return Command::INVALID;
        }

        $start = microtime(true);

        $this->connection->beginTransaction();

        try {
            $this->connection->executeStatement('TRUNCATE purchase_items, purchases, products, customers CASCADE');
            $this->seed();
            $this->connection->commit();
        } catch (\Throwable $exception) {
            $this->connection->rollBack();

            throw $exception;
        }

        $elapsed = round(microtime(true) - $start, 2);
        $purchases = $this->fetchInt('SELECT COUNT(*) FROM purchases');
        $items = $this->fetchInt('SELECT COUNT(*) FROM purchase_items');
        $identity = $this->fetchString(
            'SELECT (SELECT COALESCE(SUM(line_total), 0) FROM purchase_items)
                  - (SELECT COALESCE(SUM(discount_amount), 0) FROM purchases)
                  - (SELECT COALESCE(SUM(net_amount), 0) FROM purchases)',
        );

        $output->writeln(sprintf(
            'Seeded %d customers, %d products, %d purchases, %d items in %.2fs',
            $this->customers,
            $this->products,
            $purchases,
            $items,
            $elapsed,
        ));
        $output->writeln(sprintf('Identity check (produtos - descontos - compras = 0): %s', $identity));

        return Command::SUCCESS;
    }

    private function seed(): void
    {
        $now = date('Y-m-d H:i:s');

        $customerIds = $this->seedCustomers($now);
        $productIds = $this->seedProducts($now);
        $this->seedPurchases($customerIds, $productIds);
    }

    /**
     * @return list<string>
     */
    private function seedCustomers(string $now): array
    {
        $ids = [];
        $rows = [];

        for ($i = 0; $i < $this->customers; ++$i) {
            $id = $this->uuid4();
            $ids[] = $id;
            $rows[] = [$id, sprintf('Customer %04d', $i + 1), sprintf('customer%04d@example.com', $i + 1), $this->cpf($i), $now];

            if (count($rows) >= self::BATCH) {
                $this->insert('customers', ['id', 'name', 'email', 'document', 'created_at'], $rows);
                $rows = [];
            }
        }

        $this->insert('customers', ['id', 'name', 'email', 'document', 'created_at'], $rows);

        return $ids;
    }

    /**
     * @return list<string>
     */
    private function seedProducts(string $now): array
    {
        $ids = [];
        $rows = [];

        for ($i = 0; $i < $this->products; ++$i) {
            $id = $this->uuid4();
            $ids[] = $id;
            $rows[] = [$id, sprintf('Product %04d', $i + 1), $now];

            if (count($rows) >= self::BATCH) {
                $this->insert('products', ['id', 'name', 'created_at'], $rows);
                $rows = [];
            }
        }

        $this->insert('products', ['id', 'name', 'created_at'], $rows);

        return $ids;
    }

    /**
     * @param list<string> $customerIds
     * @param list<string> $productIds
     */
    private function seedPurchases(array $customerIds, array $productIds): void
    {
        $purchaseIds = [];
        $purchaseRows = [];
        $interval = ($this->days * 86400) / $this->purchases;

        for ($p = 0; $p < $this->purchases; ++$p) {
            $purchaseId = $this->uuid4();
            $purchaseIds[] = $purchaseId;

            $gross = 0;
            for ($j = 0; $j < $this->itemsPerPurchase; ++$j) {
                $gross += $this->quantity($p, $j) * $this->unitPrice($p, $j);
            }

            $discount = (int) round($gross * (($p % 10) / 100));
            $net = $gross - $discount;
            $purchasedAt = date('Y-m-d H:i:s', time() - (int) round($p * $interval));

            $purchaseRows[] = [
                $purchaseId,
                sprintf('PERF-%06d', $p + 1),
                $customerIds[$p % $this->customers],
                $purchasedAt,
                $this->cents($gross),
                $this->cents($discount),
                $this->cents($net),
                null,
                $purchasedAt,
            ];

            if (count($purchaseRows) >= self::BATCH) {
                $this->insert('purchases', ['id', 'reference_code', 'customer_id', 'purchased_at', 'gross_amount', 'discount_amount', 'net_amount', 'notes', 'created_at'], $purchaseRows);
                $purchaseRows = [];
            }
        }

        $this->insert('purchases', ['id', 'reference_code', 'customer_id', 'purchased_at', 'gross_amount', 'discount_amount', 'net_amount', 'notes', 'created_at'], $purchaseRows);

        $itemRows = [];
        for ($p = 0; $p < $this->purchases; ++$p) {
            for ($j = 0; $j < $this->itemsPerPurchase; ++$j) {
                $itemRows[] = [
                    $this->uuid4(),
                    $purchaseIds[$p],
                    $productIds[$this->productIndex($p, $j)],
                    $this->quantity($p, $j),
                    $this->cents($this->unitPrice($p, $j)),
                    $this->cents($this->quantity($p, $j) * $this->unitPrice($p, $j)),
                ];

                if (count($itemRows) >= self::BATCH) {
                    $this->insert('purchase_items', ['id', 'purchase_id', 'product_id', 'quantity', 'unit_price', 'line_total'], $itemRows);
                    $itemRows = [];
                }
            }
        }

        $this->insert('purchase_items', ['id', 'purchase_id', 'product_id', 'quantity', 'unit_price', 'line_total'], $itemRows);
    }

    /**
     * @param list<string>      $columns
     * @param list<list<mixed>> $rows
     */
    private function insert(string $table, array $columns, array $rows): void
    {
        if ([] === $rows) {
            return;
        }

        $columnSql = implode(', ', array_map(static fn (string $column): string => '"'.$column.'"', $columns));
        $columnCount = count($columns);
        $placeholders = [];

        foreach ($rows as $_row) {
            $placeholders[] = '('.implode(',', array_fill(0, $columnCount, '?')).')';
        }

        $flat = [];
        foreach ($rows as $row) {
            foreach ($row as $value) {
                $flat[] = $value;
            }
        }

        $this->connection->executeStatement(
            sprintf('INSERT INTO %s (%s) VALUES %s', $table, $columnSql, implode(',', $placeholders)),
            $flat,
        );
    }

    private function uuid4(): string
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

    private function cents(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $absolute = abs($cents);

        return sprintf('%s%d.%02d', $sign, intdiv($absolute, 100), $absolute % 100);
    }

    private function cpf(int $i): string
    {
        return str_pad((string) ($i + 1), 11, '0', STR_PAD_LEFT);
    }

    private function quantity(int $p, int $j): int
    {
        return (($p * 7 + $j * 3) % 5) + 1;
    }

    private function unitPrice(int $p, int $j): int
    {
        return (($p * 13 + $j * 5) % 49001) + 1000;
    }

    private function productIndex(int $p, int $j): int
    {
        return ($p * $this->itemsPerPurchase + $j) % $this->products;
    }

    private function positiveIntOption(InputInterface $input, string $name): int
    {
        $value = $input->getOption($name);

        return is_numeric($value) ? (int) $value : 0;
    }

    private function fetchInt(string $sql): int
    {
        $value = $this->connection->fetchOne($sql);

        return is_scalar($value) ? (int) $value : 0;
    }

    private function fetchString(string $sql): string
    {
        $value = $this->connection->fetchOne($sql);

        return is_scalar($value) ? (string) $value : '0';
    }
}
