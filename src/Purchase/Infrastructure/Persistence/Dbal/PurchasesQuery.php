<?php

declare(strict_types=1);

namespace App\Purchase\Infrastructure\Persistence\Dbal;

use App\Purchase\Application\Query\PurchaseFilters;
use App\Purchase\Application\Query\PurchaseListItem;
use Doctrine\DBAL\Connection;

final class PurchasesQuery
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * @return list<PurchaseListItem>
     */
    public function find(PurchaseFilters $filters, int $limit, int $offset): array
    {
        [$where, $params] = $this->buildWhere($filters);
        $params['limit'] = $limit;
        $params['offset'] = $offset;

        $sql = sprintf(
            'SELECT p.id, p.reference_code, p.purchased_at, p.gross_amount, p.discount_amount, p.net_amount, p.notes,
                    c.name AS customer_name, c.email AS customer_email, c.document AS customer_document
             FROM purchases p
             INNER JOIN customers c ON c.id = p.customer_id
             %s
             ORDER BY p.purchased_at DESC, p.id ASC
             LIMIT :limit OFFSET :offset',
            $where,
        );

        $rows = $this->connection->executeQuery($sql, $params)->fetchAllAssociative();

        if ([] === $rows) {
            return [];
        }

        $itemsByPurchase = $this->loadItems($this->collectIds($rows));

        $result = [];

        foreach ($rows as $row) {
            $result[] = new PurchaseListItem(
                referenceCode: $this->asString($row['reference_code']),
                purchasedAt: $this->formatDate($row['purchased_at']),
                grossAmount: $this->asString($row['gross_amount']),
                discountAmount: $this->asString($row['discount_amount']),
                netAmount: $this->asString($row['net_amount']),
                notes: $this->asNullableString($row['notes']),
                customerName: $this->asString($row['customer_name']),
                customerEmail: $this->asString($row['customer_email']),
                customerDocument: $this->asNullableString($row['customer_document']),
                items: $itemsByPurchase[$this->asString($row['id'])] ?? [],
            );
        }

        return $result;
    }

    public function count(PurchaseFilters $filters): int
    {
        [$where, $params] = $this->buildWhere($filters);

        $sql = sprintf(
            'SELECT COUNT(*) FROM purchases p INNER JOIN customers c ON c.id = p.customer_id %s',
            $where,
        );

        $value = $this->connection->fetchOne($sql, $params);

        return is_scalar($value) ? (int) $value : 0;
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function buildWhere(PurchaseFilters $filters): array
    {
        $conditions = [];
        $params = [];

        if (null !== $filters->referenceCode) {
            $conditions[] = 'p.reference_code = :referenceCode';
            $params['referenceCode'] = $filters->referenceCode;
        }

        if (null !== $filters->customerName) {
            $conditions[] = 'LOWER(c.name) LIKE LOWER(:customerName)';
            $params['customerName'] = '%'.$filters->customerName.'%';
        }

        if (null !== $filters->customerEmail) {
            $conditions[] = 'c.email = :customerEmail';
            $params['customerEmail'] = $filters->customerEmail;
        }

        if (null !== $filters->customerDocument) {
            $conditions[] = 'c.document = :customerDocument';
            $params['customerDocument'] = $filters->customerDocument;
        }

        if (null !== $filters->from) {
            $conditions[] = 'p.purchased_at >= :from';
            $params['from'] = $filters->from->format('Y-m-d H:i:sP');
        }

        if (null !== $filters->to) {
            $conditions[] = 'p.purchased_at <= :to';
            $params['to'] = $filters->to->format('Y-m-d H:i:sP');
        }

        if (null !== $filters->minAmount) {
            $conditions[] = 'p.net_amount >= :minAmount';
            $params['minAmount'] = $filters->minAmount;
        }

        if (null !== $filters->maxAmount) {
            $conditions[] = 'p.net_amount <= :maxAmount';
            $params['maxAmount'] = $filters->maxAmount;
        }

        $where = [] === $conditions ? '' : ' WHERE '.implode(' AND ', $conditions);

        return [$where, $params];
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<string>
     */
    private function collectIds(array $rows): array
    {
        $ids = [];

        foreach ($rows as $row) {
            $ids[] = $this->asString($row['id']);
        }

        return $ids;
    }

    /**
     * @param list<string> $purchaseIds
     *
     * @return array<string, list<array{productName: string, quantity: int, unitPrice: string, lineTotal: string}>>
     */
    private function loadItems(array $purchaseIds): array
    {
        $placeholders = implode(',', array_fill(0, count($purchaseIds), '?'));

        $rows = $this->connection->executeQuery(
            sprintf(
                'SELECT pi.purchase_id, pr.name, pi.quantity, pi.unit_price, pi.line_total
                 FROM purchase_items pi
                 INNER JOIN products pr ON pr.id = pi.product_id
                 WHERE pi.purchase_id IN (%s)
                 ORDER BY pi.purchase_id ASC',
                $placeholders,
            ),
            $purchaseIds,
        )->fetchAllAssociative();

        $grouped = [];

        foreach ($rows as $row) {
            $grouped[$this->asString($row['purchase_id'])][] = [
                'productName' => $this->asString($row['name']),
                'quantity' => $this->asInt($row['quantity']),
                'unitPrice' => $this->asString($row['unit_price']),
                'lineTotal' => $this->asString($row['line_total']),
            ];
        }

        return $grouped;
    }

    private function asString(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private function asInt(mixed $value): int
    {
        return is_scalar($value) ? (int) $value : 0;
    }

    private function asNullableString(mixed $value): ?string
    {
        if (null === $value) {
            return null;
        }

        return is_scalar($value) ? (string) $value : null;
    }

    private function formatDate(mixed $value): string
    {
        if (!is_string($value) || '' === $value) {
            return '';
        }

        try {
            return (new \DateTimeImmutable($value))->format(\DateTimeInterface::ATOM);
        } catch (\Exception) {
            return $value;
        }
    }
}
