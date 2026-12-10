<?php

declare(strict_types=1);

/*
 * Performance seeder for the EXPLAIN ANALYZE benchmark.
 *
 * Seeds 1,000 customers, 1,000 products, 50,000 purchases and 200,000
 * purchase_items (4 per purchase). Amounts are generated deterministically so
 * the identity "produtos - descontos = compras" always closes:
 *   SUM(line_total) - SUM(discount_amount) = SUM(net_amount)
 *
 * Run inside the PHP container:
 *   docker compose exec php php bin/seed_performance_data.php
 */

require __DIR__.'/perf_bootstrap.php';

const CUSTOMERS = 1000;
const PRODUCTS = 1000;
const PURCHASES = 50000;
const ITEMS_PER_PURCHASE = 4;
const BATCH = 5000;

/**
 * @param list<string>      $columns
 * @param list<list<mixed>> $rows
 */
function insert(PDO $pdo, string $table, array $columns, array $rows): void
{
    if ([] === $rows) {
        return;
    }

    $colSql = implode(', ', array_map(static fn (string $c): string => '"'.$c.'"', $columns));
    $colCount = count($columns);
    $placeholders = [];

    foreach ($rows as $_row) {
        $placeholders[] = '('.implode(',', array_fill(0, $colCount, '?')).')';
    }

    $sql = sprintf('INSERT INTO %s (%s) VALUES %s', $table, $colSql, implode(',', $placeholders));

    $flat = [];
    foreach ($rows as $row) {
        foreach ($row as $value) {
            $flat[] = $value;
        }
    }

    $pdo->prepare($sql)->execute($flat);
}

function uuid4(): string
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

function cents(int $cents): string
{
    $sign = $cents < 0 ? '-' : '';
    $abs = abs($cents);

    return sprintf('%s%d.%02d', $sign, intdiv($abs, 100), $abs % 100);
}

function cpf(int $i): string
{
    return str_pad((string) ($i + 1), 11, '0', STR_PAD_LEFT);
}

$quantity = static fn (int $p, int $j): int => (($p * 7 + $j * 3) % 5) + 1;
$unitPrice = static fn (int $p, int $j): int => (($p * 13 + $j * 5) % 49001) + 1000;
$productIndex = static fn (int $p, int $j): int => ($p * ITEMS_PER_PURCHASE + $j) % PRODUCTS;

$pdo = perf_pdo();
$start = microtime(true);

$pdo->beginTransaction();
$pdo->exec('TRUNCATE purchase_items, purchases, products, customers CASCADE');

$now = date('Y-m-d H:i:s');

// Customers.
$customerIds = [];
$customerRows = [];
for ($i = 0; $i < CUSTOMERS; ++$i) {
    $id = uuid4();
    $customerIds[] = $id;
    $customerRows[] = [
        $id,
        sprintf('Customer %04d', $i + 1),
        sprintf('customer%04d@example.com', $i + 1),
        cpf($i),
        $now,
    ];
}
insert($pdo, 'customers', ['id', 'name', 'email', 'document', 'created_at'], $customerRows);

// Products.
$productIds = [];
$productRows = [];
for ($i = 0; $i < PRODUCTS; ++$i) {
    $id = uuid4();
    $productIds[] = $id;
    $productRows[] = [$id, sprintf('Product %04d', $i + 1), $now];
}
insert($pdo, 'products', ['id', 'name', 'created_at'], $productRows);

// Purchases (phase 1).
$purchaseIds = [];
$purchaseRows = [];
for ($p = 0; $p < PURCHASES; ++$p) {
    $purchaseId = uuid4();
    $purchaseIds[] = $purchaseId;

    $gross = 0;
    for ($j = 0; $j < ITEMS_PER_PURCHASE; ++$j) {
        $gross += $quantity($p, $j) * $unitPrice($p, $j);
    }

    $discount = (int) round($gross * 0.05);
    $net = $gross - $discount;

    $purchaseRows[] = [
        $purchaseId,
        sprintf('PERF-%06d', $p + 1),
        $customerIds[$p % CUSTOMERS],
        date('Y-m-d H:i:s', time() - (($p * 631) % 31536000)),
        cents($gross),
        cents($discount),
        cents($net),
        null,
        date('Y-m-d H:i:s', time() - (($p * 631) % 31536000)),
    ];

    if (count($purchaseRows) >= BATCH) {
        insert($pdo, 'purchases', ['id', 'reference_code', 'customer_id', 'purchased_at', 'gross_amount', 'discount_amount', 'net_amount', 'notes', 'created_at'], $purchaseRows);
        $purchaseRows = [];
    }
}
insert($pdo, 'purchases', ['id', 'reference_code', 'customer_id', 'purchased_at', 'gross_amount', 'discount_amount', 'net_amount', 'notes', 'created_at'], $purchaseRows);

// Purchase items (phase 2).
$itemRows = [];
for ($p = 0; $p < PURCHASES; ++$p) {
    $purchaseId = $purchaseIds[$p];

    for ($j = 0; $j < ITEMS_PER_PURCHASE; ++$j) {
        $itemRows[] = [
            uuid4(),
            $purchaseId,
            $productIds[$productIndex($p, $j)],
            $quantity($p, $j),
            cents($unitPrice($p, $j)),
            cents($quantity($p, $j) * $unitPrice($p, $j)),
        ];

        if (count($itemRows) >= BATCH) {
            insert($pdo, 'purchase_items', ['id', 'purchase_id', 'product_id', 'quantity', 'unit_price', 'line_total'], $itemRows);
            $itemRows = [];
        }
    }
}
insert($pdo, 'purchase_items', ['id', 'purchase_id', 'product_id', 'quantity', 'unit_price', 'line_total'], $itemRows);

$pdo->commit();

$elapsed = round(microtime(true) - $start, 2);

$purchases = (int) $pdo->query('SELECT COUNT(*) FROM purchases')->fetchColumn();
$items = (int) $pdo->query('SELECT COUNT(*) FROM purchase_items')->fetchColumn();
$identity = (string) $pdo->query(
    'SELECT (SELECT COALESCE(SUM(line_total), 0) FROM purchase_items)
          - (SELECT COALESCE(SUM(discount_amount), 0) FROM purchases)
          - (SELECT COALESCE(SUM(net_amount), 0) FROM purchases)',
)->fetchColumn();

printf("Seeded %d customers, %d products, %d purchases, %d items in %.2fs\n", CUSTOMERS, PRODUCTS, $purchases, $items, $elapsed);
printf("Identity check (produtos - descontos - compras = 0): %s\n", $identity);
