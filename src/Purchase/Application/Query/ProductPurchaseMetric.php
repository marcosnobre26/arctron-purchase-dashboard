<?php

declare(strict_types=1);

namespace App\Purchase\Application\Query;

/**
 * Read-model projection of an aggregated purchase metric grouped by product.
 *
 * The meaning of `amount` (total or average) is determined by the query method
 * that produced it, e.g. PurchaseMetricsQuery::totalProductsAmountByProduct()
 * versus PurchaseMetricsQuery::averageProductsAmountByProduct().
 */
final readonly class ProductPurchaseMetric
{
    public function __construct(
        public string $productId,
        public string $productName,
        public string $amount,
    ) {
    }
}
