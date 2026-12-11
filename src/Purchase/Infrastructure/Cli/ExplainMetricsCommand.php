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
    name: 'app:explain-metrics',
    description: 'Runs EXPLAIN (ANALYZE, BUFFERS, FORMAT JSON) on the eleven purchase metrics and prints a summary table.',
)]
final class ExplainMetricsCommand extends Command
{
    /**
     * The SQL mirrors PurchaseMetricsQuery (unfiltered, full-table variants).
     *
     * @var array<string, string>
     */
    private const METRICS = [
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

    /** @var list<string> */
    private const SCAN_TYPES = ['Seq Scan', 'Index Scan', 'Index Only Scan', 'Bitmap Heap Scan', 'Bitmap Index Scan'];

    public function __construct(
        private readonly Connection $connection,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'min-ms',
            null,
            InputOption::VALUE_REQUIRED,
            'Only report metrics at or above this execution time in milliseconds.',
            '0.0',
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $minMs = $this->floatOption($input, 'min-ms');

        $rows = [];

        foreach (self::METRICS as $name => $sql) {
            $plan = $this->explainPlan($sql);
            $executionTime = isset($plan['Execution Time']) && is_numeric($plan['Execution Time'])
                ? (float) $plan['Execution Time']
                : 0.0;

            if ($executionTime < $minMs) {
                continue;
            }

            $nodes = [];
            $this->collectNodes(isset($plan['Plan']) && is_array($plan['Plan']) ? $plan['Plan'] : [], $nodes);

            $scanNodes = array_values(array_filter(
                $nodes,
                static fn (string $node): bool => str_starts_with($node, 'Seq Scan')
                    || str_starts_with($node, 'Index Scan')
                    || str_starts_with($node, 'Index Only Scan')
                    || str_starts_with($node, 'Bitmap Heap Scan')
                    || str_starts_with($node, 'Bitmap Index Scan'),
            ));

            $indexUsed = false;
            foreach ($scanNodes as $scanNode) {
                foreach (self::SCAN_TYPES as $scanType) {
                    if ('Seq Scan' !== $scanType && str_contains($scanNode, $scanType)) {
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

        $this->render($rows, $output);

        return Command::SUCCESS;
    }

    /**
     * @return array<string, mixed>
     */
    private function explainPlan(string $sql): array
    {
        $json = $this->connection->fetchOne('EXPLAIN (ANALYZE, BUFFERS, FORMAT JSON) '.$sql);
        $jsonText = is_scalar($json) ? (string) $json : '';

        $decoded = json_decode($jsonText, true, flags: JSON_THROW_ON_ERROR);

        if (!is_array($decoded) || !isset($decoded[0]) || !is_array($decoded[0])) {
            return [];
        }

        /** @var array<string, mixed> $plan */
        $plan = $decoded[0];

        return $plan;
    }

    /**
     * @param array<mixed> $node
     * @param list<string> $out
     */
    private function collectNodes(array $node, array &$out): void
    {
        $type = $this->nodeString($node, 'Node Type');
        $description = '' === $type ? 'Unknown' : $type;

        $relation = $this->nodeString($node, 'Relation Name');
        if ('' !== $relation) {
            $description .= ' on '.$relation;
        }

        $index = $this->nodeString($node, 'Index Name');
        if ('' !== $index) {
            $description .= ' using '.$index;
        }

        $out[] = $description;

        $children = $node['Plans'] ?? [];
        if (is_array($children)) {
            foreach ($children as $child) {
                if (is_array($child)) {
                    $this->collectNodes($child, $out);
                }
            }
        }
    }

    /**
     * @param array<mixed> $node
     */
    private function nodeString(array $node, string $key): string
    {
        $value = $node[$key] ?? null;

        return is_scalar($value) ? (string) $value : '';
    }

    private function floatOption(InputInterface $input, string $name): float
    {
        $value = $input->getOption($name);

        return is_numeric($value) ? (float) $value : 0.0;
    }

    /**
     * @param list<array{metric: string, scan: string, time: float, index: string}> $rows
     */
    private function render(array $rows, OutputInterface $output): void
    {
        if ([] === $rows) {
            $output->writeln('No metrics matched the filter.');

            return;
        }

        $metricWidth = 6;
        $scanWidth = 4;
        $timeWidth = 10;
        $indexWidth = 12;

        foreach ($rows as $row) {
            $metricWidth = max($metricWidth, mb_strlen($row['metric']));
            $scanWidth = max($scanWidth, mb_strlen($row['scan']));
            $timeWidth = max($timeWidth, mb_strlen((string) round($row['time'], 3)));
            $indexWidth = max($indexWidth, mb_strlen($row['index']));
        }

        $widths = [
            'metric' => $metricWidth,
            'scan' => $scanWidth,
            'time' => $timeWidth,
            'index' => $indexWidth,
        ];

        $output->writeln($this->renderLine(['Métrica', 'Tipo de scan', 'Tempo (ms)', 'Índice usado'], $widths));
        $output->writeln('|-'.str_repeat('-', $metricWidth).'-|-'.str_repeat('-', $scanWidth).'-|-'.str_repeat('-', $timeWidth).'-|-'.str_repeat('-', $indexWidth).'-|');

        foreach ($rows as $row) {
            $output->writeln($this->renderLine([
                $row['metric'],
                $row['scan'],
                (string) round($row['time'], 3),
                $row['index'],
            ], $widths));
        }

        $output->writeln('');
        $output->writeln('Seq Scans detectados (candidatos a índice):');

        foreach ($rows as $row) {
            if (str_contains($row['scan'], 'Seq Scan')) {
                $output->writeln('  - '.$row['metric'].': '.$row['scan']);
            }
        }
    }

    /**
     * @param list<string>                                         $cells
     * @param array{metric: int, scan: int, time: int, index: int} $widths
     */
    private function renderLine(array $cells, array $widths): string
    {
        return '| '.implode(' | ', [
            str_pad($cells[0], $widths['metric']),
            str_pad($cells[1], $widths['scan']),
            str_pad($cells[2], $widths['time']),
            str_pad($cells[3], $widths['index']),
        ]).' |';
    }
}
