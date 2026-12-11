<?php

declare(strict_types=1);

namespace App\Purchase\Application\Command;

use App\Purchase\Domain\Model\Purchase;

final readonly class RegisterPurchaseResult
{
    public function __construct(
        public Purchase $purchase,
        public bool $created,
    ) {
    }
}
