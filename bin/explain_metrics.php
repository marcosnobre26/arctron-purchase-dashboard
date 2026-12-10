<?php

declare(strict_types=1);

/*
 * Runs EXPLAIN (ANALYZE, BUFFERS, FORMAT JSON) for each of the eleven purchase
 * metrics and prints a Markdown table with the scan type, real execution time
 * and whether an index was used.
 *
 * The SQL below mirrors PurchaseMetricsQuery (unfiltered, full-table variants).
 *
 * Run inside the PHP container:
 *   docker compose exec php php bin/explain_metrics.php
 */

require __DIR__.'/perf_bootstrap.php';

/** @var array<string, string> $metrics */
$metrics = [
    '1. Quantidade de compras' => 'SELECT COUNT(*) FROM purchases',
    '2. Valor total de compras' => 'SELECT COALESCE(SUM(net_amount), 0) FROM purchases',
    '3. Valor médio de compras' => 'SELECT COALESCE(ROUND(AVG(net_amount), 2), 0) FROM purchases',
    '4. Valor total de descontos' => 'SELECT COALESCE(SUM(discount_amount), 0) FROM purchases',
    '5. Valor médio de descontos' => 'SELECT COALESCE(ROUND(AVG(discount_amount), 2), 0) FROM purchases',
    '6. Valor total de produtos' => 'SELECT COALESCE(SUM(pi.line_total), 0) FROM purchase_items pi INNER JOIN purchases p ON p.id = pi.purchase_id',
    '7. Valor médio de produtos' => 'SELECT COALESCE(ROUND(AVG(pi.unit_price), 2), 0) FROM purchase_items pi INNER JOIN purchases p ON p.id = pi.purchase_id',
    '8. Valor total de compras por cliente' => 'SELECT p.customer_id, c.name, SUM(p.net_amount) AS amount FROM purchases p INNER JOIN customers c ON c.id = p.customer_id GROUP BY p.customer_id, c.name ORDER BY c.name ASC, p.customer_id ASC',
    '9. Valor médio de compras por cliente' => 'SELECT p.customer_id, c.name, ROUND(AVG(p.net_amount), 2) AS amount FROM purchases p INNER JOIN customers c ON c.id = p.customer_id GROUP BY p.customer_id, c.name ORDER BY c.name ASC, p.customer_id ASC',
    '10. Valor total de compras por produto' => 'SELECT pi.product_id, pr.name, SUM(pi.line_total) AS amount FROM purchase_items pi INNER JOIN products pr ON pr.id = pi.product_id INNER JOIN purchases p ON p.id = pi.purchase_id GROUP BY pi.product_id, pr.name ORDER BY pr.name ASC, pi.product_id ASC',
    '11. Valor médio de compras por produto' => 'SELECT pi.product_id, pr.name, ROUND(AVG(pi.line_total), 2) AS amount FROM purchase_items pi INNER JOIN products pr ON pr.id = pi.product_id INNER JOIN purchases p ON p.id = pi.purchase_id GROUP BY pi.product_id, pr.name ORDER BY pr.name ASC, pi.product_id ASC',
];

/**
 * @param array<string, mixed> $node
 * @param list<string>         $out
 */
function collectNodes(array $node, array &$out): void
{
    $type = (string) ($node['Node Type'] ?? 'Unknown');
    $desc = $type;

    if (isset($node['Relation Name'])) {
        $desc .= ' on '.$node['Relation Name'];
    }
    if (isset($node['Index Name'])) {
        $desc .= ' using '.$node['Index Name'];
    }

    $out[] = $desc;

    foreach (($node['Plans'] ?? []) as $child) {
        if (is_array($child)) {
            collectNodes($child, $out);
        }
    }
}

$pdo = perf_pdo();
$scanTypes = ['Seq Scan', 'Index Scan', 'Index Only Scan', 'Bitmap Heap Scan', 'Bitmap Index Scan'];

$rows = [];

foreach ($metrics as $name => $sql) {
    $json = $pdo->query('EXPLAIN (ANALYZE, BUFFERS, FORMAT JSON) '.$sql)->fetchColumn();
    /** @var list<array<string, mixed>> $plan */
    $plan = json_decode((string) $json, true, flags: JSON_THROW_ON_ERROR);

    $top = $plan[0] ?? [];
    $executionTime = (float) ($top['Execution Time'] ?? 0.0);

    $nodes = [];
    collectNodes(is_array($top['Plan'] ?? null) ? $top['Plan'] : [], $nodes);

    $scanNodes = array_values(array_filter(
        $nodes,
        static fn (string $n): bool => str_starts_with($n, 'Seq Scan')
            || str_starts_with($n, 'Index Scan')
            || str_starts_with($n, 'Index Only Scan')
            || str_starts_with($n, 'Bitmap Heap Scan')
            || str_starts_with($n, 'Bitmap Index Scan'),
    ));

    $indexUsed = false;
    foreach ($scanNodes as $scanNode) {
        foreach ($scanTypes as $scanType) {
            if (str_contains($scanNode, $scanType) && 'Seq Scan' !== $scanType) {
                $indexUsed = true;
                break 2;
            }
        }
    }

    $rows[] = [
        'metric' => $name,
        'scan' => [] === $scanNodes ? implode(' + ', $nodes) : implode(' + ', $scanNodes),
        'time' => $executionTime,
        'index' => $indexUsed ? 'sim' : 'não',
    ];
}

$widths = [
    'metric' => max(array_map(static fn (array $r): int => mb_strlen($r['metric']), $rows)),
    'scan' => max(array_map(static fn (array $r): int => mb_strlen($r['scan']), $rows)),
    'time' => max(array_map(static fn (array $r): int => mb_strlen((string) $r['time']), $rows)),
    'index' => 12,
];
$widths['metric'] = max($widths['metric'], 6);
$widths['scan'] = max($widths['scan'], 4);
$widths['time'] = max($widths['time'], 10);
$widths['index'] = max($widths['index'], 12);

$line = function (array $cells) use ($widths): string {
    return '| '.implode(' | ', [
        str_pad($cells[0], $widths['metric']),
        str_pad($cells[1], $widths['scan']),
        str_pad($cells[2], $widths['time']),
        str_pad($cells[3], $widths['index']),
    ]).' |';
};

$separator = '|-'.str_repeat('-', $widths['metric']).'-|-'.str_repeat('-', $widths['scan']).'-|-'.str_repeat('-', $widths['time']).'-|-'.str_repeat('-', $widths['index']).'-|';

echo $line(['Métrica', 'Tipo de scan', 'Tempo (ms)', 'Índice usado'])."\n";
echo $separator."\n";

foreach ($rows as $row) {
    echo $line([
        $row['metric'],
        $row['scan'],
        (string) round($row['time'], 3),
        $row['index'],
    ])."\n";
}

$seqScans = array_filter($rows, static fn (array $r): bool => str_contains($r['scan'], 'Seq Scan'));

echo "\nSeq Scans detectados (candidatos a índice):\n";
foreach ($seqScans as $row) {
    echo '  - '.$row['metric'].': '.$row['scan']."\n";
}
