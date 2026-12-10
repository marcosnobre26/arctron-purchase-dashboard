<?php

declare(strict_types=1);

namespace App\Purchase\Application\Query;

/**
 * Read-model projection of an aggregated purchase metric grouped by customer.
 *
 * The meaning of `amount` (total or average) is determined by the query method
 * that produced it, e.g. PurchaseMetricsQuery::totalNetAmountByCustomer() versus
 * PurchaseMetricsQuery::averageNetAmountByCustomer().
 */
final readonly class CustomerPurchaseMetric
{
    public function __construct(
        public string $customerId,
        public string $customerName,
        public string $amount,
    ) {
    }
}
