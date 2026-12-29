<?php

declare(strict_types=1);

namespace App\Purchase\Infrastructure\Persistence\Dbal;

use App\Purchase\Application\Query\CustomerPurchaseMetric;
use App\Purchase\Application\Query\ProductPurchaseMetric;
use Doctrine\DBAL\Connection;

/**
 * Read model that answers the eleven aggregated purchase metrics of the
 * challenge using raw SQL over the DBAL Connection.
 *
 * Every metric reads the column that belongs to it, never deriving a value by
 * subtracting another metric in SQL or PHP:
 *   - "compras"                    -> purchases.net_amount
 *   - "descontos"                  -> purchases.discount_amount
 *   - "produtos" (valor total)     -> purchase_items.line_total
 *   - "produtos" (valor médio)     -> purchase_items.unit_price
 *   - "compras por produto"        -> purchase_items.line_total
 *
 * Money values are returned as decimal strings (PostgreSQL NUMERIC). Averages
 * are rounded to two decimals in SQL for currency display.
 */
final class PurchaseMetricsQuery
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * Quantidade de compras: COUNT(*) FROM purchases.
     */
    public function countPurchases(?\DateTimeImmutable $from = null, ?\DateTimeImmutable $to = null): int
    {
        $conditions = [];
        $params = [];
        $this->addDateConditions($conditions, $params, 'purchased_at', $from, $to);

        $sql = 'SELECT COUNT(*) FROM purchases'.$this->where($conditions);

        return $this->fetchInt($sql, $params);
    }

    /**
     * Valor total de compras: SUM(purchases.net_amount).
     */
    public function totalNetAmount(?\DateTimeImmutable $from = null, ?\DateTimeImmutable $to = null): string
    {
        $conditions = [];
        $params = [];
        $this->addDateConditions($conditions, $params, 'purchased_at', $from, $to);

        $sql = 'SELECT COALESCE(SUM(net_amount), 0) FROM purchases'.$this->where($conditions);

        return $this->fetchString($sql, $params);
    }

    /**
     * Valor médio de compras: AVG(purchases.net_amount).
     */
    public function averageNetAmount(?\DateTimeImmutable $from = null, ?\DateTimeImmutable $to = null): string
    {
        $conditions = [];
        $params = [];
        $this->addDateConditions($conditions, $params, 'purchased_at', $from, $to);

        $sql = 'SELECT COALESCE(ROUND(AVG(net_amount), 2), 0) FROM purchases'.$this->where($conditions);

        return $this->fetchString($sql, $params);
    }

    /**
     * Valor total de descontos: SUM(purchases.discount_amount).
     */
    public function totalDiscountAmount(?\DateTimeImmutable $from = null, ?\DateTimeImmutable $to = null): string
    {
        $conditions = [];
        $params = [];
        $this->addDateConditions($conditions, $params, 'purchased_at', $from, $to);

        $sql = 'SELECT COALESCE(SUM(discount_amount), 0) FROM purchases'.$this->where($conditions);

        return $this->fetchString($sql, $params);
    }

    /**
     * Valor médio de descontos: AVG(purchases.discount_amount).
     */
    public function averageDiscountAmount(?\DateTimeImmutable $from = null, ?\DateTimeImmutable $to = null): string
    {
        $conditions = [];
        $params = [];
        $this->addDateConditions($conditions, $params, 'purchased_at', $from, $to);

        $sql = 'SELECT COALESCE(ROUND(AVG(discount_amount), 2), 0) FROM purchases'.$this->where($conditions);

        return $this->fetchString($sql, $params);
    }

    /**
     * Valor total de produtos: SUM(purchase_items.line_total).
     */
    public function totalProductsAmount(?\DateTimeImmutable $from = null, ?\DateTimeImmutable $to = null): string
    {
        $conditions = [];
        $params = [];
        $this->addDateConditions($conditions, $params, 'p.purchased_at', $from, $to);

        $sql = sprintf(
            'SELECT COALESCE(SUM(pi.line_total), 0)
             FROM purchase_items pi
             INNER JOIN purchases p ON p.id = pi.purchase_id
             %s',
            $this->where($conditions),
        );

        return $this->fetchString($sql, $params);
    }

    /**
     * Valor médio de produtos: AVG(purchase_items.unit_price).
     */
    public function averageProductUnitPrice(?\DateTimeImmutable $from = null, ?\DateTimeImmutable $to = null): string
    {
        $conditions = [];
        $params = [];
        $this->addDateConditions($conditions, $params, 'p.purchased_at', $from, $to);

        $sql = sprintf(
            'SELECT COALESCE(ROUND(AVG(pi.unit_price), 2), 0)
             FROM purchase_items pi
             INNER JOIN purchases p ON p.id = pi.purchase_id
             %s',
            $this->where($conditions),
        );

        return $this->fetchString($sql, $params);
    }

    /**
     * Valor total de compras por cliente: SUM(purchases.net_amount) grouped by customer.
     *
     * @return list<CustomerPurchaseMetric>
     */
    public function totalNetAmountByCustomer(?\DateTimeImmutable $from = null, ?\DateTimeImmutable $to = null, ?int $limit = null, int $offset = 0): array
    {
        $conditions = [];
        $params = [];
        $this->addDateConditions($conditions, $params, 'p.purchased_at', $from, $to);
        $limitClause = $this->applyLimitOffset($params, $limit, $offset);

        $sql = sprintf(
            'SELECT p.customer_id, c.name, SUM(p.net_amount) AS amount
             FROM purchases p
             INNER JOIN customers c ON c.id = p.customer_id
             %s
             GROUP BY p.customer_id, c.name
             ORDER BY c.name ASC, p.customer_id ASC%s',
            $this->where($conditions),
            $limitClause,
        );

        $rows = $this->connection->executeQuery($sql, $params)->fetchAllAssociative();

        return array_map(
            fn (array $row): CustomerPurchaseMetric => new CustomerPurchaseMetric(
                customerId: $this->asString($row['customer_id']),
                customerName: $this->asString($row['name']),
                amount: $this->asString($row['amount']),
            ),
            $rows,
        );
    }

    /**
     * Valor médio de compras por cliente: AVG(purchases.net_amount) grouped by customer.
     *
     * @return list<CustomerPurchaseMetric>
     */
    public function averageNetAmountByCustomer(?\DateTimeImmutable $from = null, ?\DateTimeImmutable $to = null, ?int $limit = null, int $offset = 0): array
    {
        $conditions = [];
        $params = [];
        $this->addDateConditions($conditions, $params, 'p.purchased_at', $from, $to);
        $limitClause = $this->applyLimitOffset($params, $limit, $offset);

        $sql = sprintf(
            'SELECT p.customer_id, c.name, ROUND(AVG(p.net_amount), 2) AS amount
             FROM purchases p
             INNER JOIN customers c ON c.id = p.customer_id
             %s
             GROUP BY p.customer_id, c.name
             ORDER BY c.name ASC, p.customer_id ASC%s',
            $this->where($conditions),
            $limitClause,
        );

        $rows = $this->connection->executeQuery($sql, $params)->fetchAllAssociative();

        return array_map(
            fn (array $row): CustomerPurchaseMetric => new CustomerPurchaseMetric(
                customerId: $this->asString($row['customer_id']),
                customerName: $this->asString($row['name']),
                amount: $this->asString($row['amount']),
            ),
            $rows,
        );
    }

    /**
     * Valor total de compras por produto: SUM(purchase_items.line_total) grouped by product.
     *
     * @return list<ProductPurchaseMetric>
     */
    public function totalProductsAmountByProduct(?\DateTimeImmutable $from = null, ?\DateTimeImmutable $to = null, ?int $limit = null, int $offset = 0): array
    {
        $conditions = [];
        $params = [];
        $this->addDateConditions($conditions, $params, 'p.purchased_at', $from, $to);
        $limitClause = $this->applyLimitOffset($params, $limit, $offset);

        $sql = sprintf(
            'SELECT pi.product_id, pr.name, SUM(pi.line_total) AS amount
             FROM purchase_items pi
             INNER JOIN products pr ON pr.id = pi.product_id
             INNER JOIN purchases p ON p.id = pi.purchase_id
             %s
             GROUP BY pi.product_id, pr.name
             ORDER BY pr.name ASC, pi.product_id ASC%s',
            $this->where($conditions),
            $limitClause,
        );

        $rows = $this->connection->executeQuery($sql, $params)->fetchAllAssociative();

        return array_map(
            fn (array $row): ProductPurchaseMetric => new ProductPurchaseMetric(
                productId: $this->asString($row['product_id']),
                productName: $this->asString($row['name']),
                amount: $this->asString($row['amount']),
            ),
            $rows,
        );
    }

    /**
     * Valor médio de compras por produto: AVG(purchase_items.line_total) grouped by product.
     *
     * @return list<ProductPurchaseMetric>
     */
    public function averageProductsAmountByProduct(?\DateTimeImmutable $from = null, ?\DateTimeImmutable $to = null, ?int $limit = null, int $offset = 0): array
    {
        $conditions = [];
        $params = [];
        $this->addDateConditions($conditions, $params, 'p.purchased_at', $from, $to);
        $limitClause = $this->applyLimitOffset($params, $limit, $offset);

        $sql = sprintf(
            'SELECT pi.product_id, pr.name, ROUND(AVG(pi.line_total), 2) AS amount
             FROM purchase_items pi
             INNER JOIN products pr ON pr.id = pi.product_id
             INNER JOIN purchases p ON p.id = pi.purchase_id
             %s
             GROUP BY pi.product_id, pr.name
             ORDER BY pr.name ASC, pi.product_id ASC%s',
            $this->where($conditions),
            $limitClause,
        );

        $rows = $this->connection->executeQuery($sql, $params)->fetchAllAssociative();

        return array_map(
            fn (array $row): ProductPurchaseMetric => new ProductPurchaseMetric(
                productId: $this->asString($row['product_id']),
                productName: $this->asString($row['name']),
                amount: $this->asString($row['amount']),
            ),
            $rows,
        );
    }

    /**
     * @param array<string, mixed> $params
     */
    private function fetchInt(string $sql, array $params): int
    {
        $value = $this->connection->fetchOne($sql, $params);

        return is_scalar($value) ? (int) $value : 0;
    }

    /**
     * @param array<string, mixed> $params
     */
    private function fetchString(string $sql, array $params): string
    {
        $value = $this->connection->fetchOne($sql, $params);

        return is_scalar($value) ? (string) $value : '0';
    }

    private function asString(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * @param list<string> $conditions
     */
    private function where(array $conditions): string
    {
        return [] === $conditions ? '' : ' WHERE '.implode(' AND ', $conditions);
    }

    /**
     * @param array<string, mixed> $params
     */
    private function applyLimitOffset(array &$params, ?int $limit, int $offset): string
    {
        if (null === $limit) {
            return '';
        }

        $params['limit'] = $limit;
        $params['offset'] = $offset;

        return ' LIMIT :limit OFFSET :offset';
    }

    /**
     * @param list<string>         $conditions
     * @param array<string, mixed> $params
     */
    private function addDateConditions(
        array &$conditions,
        array &$params,
        string $column,
        ?\DateTimeImmutable $from,
        ?\DateTimeImmutable $to,
    ): void {
        if (null !== $from) {
            $conditions[] = sprintf('%s >= :from', $column);
            $params['from'] = $from->format('Y-m-d H:i:sP');
        }

        if (null !== $to) {
            $conditions[] = sprintf('%s <= :to', $column);
            $params['to'] = $to->format('Y-m-d H:i:sP');
        }
    }
}
