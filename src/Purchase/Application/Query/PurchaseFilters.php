<?php

declare(strict_types=1);

namespace App\Purchase\Application\Query;

final readonly class PurchaseFilters
{
    public function __construct(
        public ?string $referenceCode = null,
        public ?string $customerName = null,
        public ?string $customerEmail = null,
        public ?string $customerDocument = null,
        public ?\DateTimeImmutable $from = null,
        public ?\DateTimeImmutable $to = null,
        public ?string $minAmount = null,
        public ?string $maxAmount = null,
    ) {
    }
}
