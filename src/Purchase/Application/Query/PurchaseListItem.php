<?php

declare(strict_types=1);

namespace App\Purchase\Application\Query;

final readonly class PurchaseListItem
{
    /**
     * @param list<array{productName: string, quantity: int, unitPrice: string, lineTotal: string}> $items
     */
    public function __construct(
        public string $referenceCode,
        public string $purchasedAt,
        public string $grossAmount,
        public string $discountAmount,
        public string $netAmount,
        public ?string $notes,
        public string $customerName,
        public string $customerEmail,
        public ?string $customerDocument,
        public array $items,
    ) {
    }
}
